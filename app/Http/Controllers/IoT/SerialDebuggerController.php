<?php

namespace App\Http\Controllers\IoT;

use App\Actions\Hardware\IngestManualHexFrameAction;
use App\Actions\Hardware\SimulateSerialFrameAction;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\SerialDebugLog;
use App\Services\Hardware\ModbusRtuCodecService;
use App\Services\Tenancy\SchoolContextResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SerialDebuggerController extends Controller
{
    public function index(
        Request $request,
        SchoolContextResolver $contextResolver,
        ModbusRtuCodecService $codec
    ): View {
        $user = $request->user();
        $context = $contextResolver->resolve($request, $user);

        $targetSchoolId = $context->targetSchoolId;
        $selectedSchoolId = $context->selectedSchoolId;
        $schools = $context->schools;
        $isSuperuser = $context->isSuperuser;

        $devices = Device::query()
            ->when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->orderBy('code')
            ->get();

        $selectedDeviceId = $request->query('device_id');
        $selectedStatus = $request->query('status');
        $selectedDirection = $request->query('direction');

        $validDevice = null;
        if ($selectedDeviceId !== null && $selectedDeviceId !== '') {
            $validDevice = $devices->first(
                fn (Device $d): bool => (string) $d->id === (string) $selectedDeviceId || $d->code === (string) $selectedDeviceId
            );
        }

        $logsQuery = SerialDebugLog::query()
            ->with(['device', 'school'])
            ->when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->when($validDevice, fn ($q) => $q->where('device_id', $validDevice->id))
            ->when(
                in_array($selectedStatus, [
                    SerialDebugLog::STATUS_OK,
                    SerialDebugLog::STATUS_CRC_ERROR,
                    SerialDebugLog::STATUS_TIMEOUT,
                    SerialDebugLog::STATUS_INVALID_FRAME,
                ], true),
                fn ($q) => $q->where('status', $selectedStatus)
            )
            ->when(
                in_array($selectedDirection, [
                    SerialDebugLog::DIRECTION_TX,
                    SerialDebugLog::DIRECTION_RX,
                ], true),
                fn ($q) => $q->where('direction', $selectedDirection)
            )
            ->orderByDesc('recorded_at')
            ->orderByDesc('id');

        $logs = $logsQuery->limit(50)->get();

        $summaryBase = SerialDebugLog::query()
            ->when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->when($validDevice, fn ($q) => $q->where('device_id', $validDevice->id));

        $stats = [
            'total' => (clone $summaryBase)->count(),
            'ok' => (clone $summaryBase)->where('status', SerialDebugLog::STATUS_OK)->count(),
            'errors' => (clone $summaryBase)->whereIn('status', [
                SerialDebugLog::STATUS_CRC_ERROR,
                SerialDebugLog::STATUS_TIMEOUT,
                SerialDebugLog::STATUS_INVALID_FRAME,
            ])->count(),
        ];

        $sampleNormal = $codec->encode7in1Response([
            'humidity' => 68.5,
            'temperature' => 26.2,
            'ec' => 1650,
            'ph' => 6.4,
            'nitrogen' => 112,
            'phosphorus' => 54,
            'potassium' => 185,
        ]);

        $sampleCrcError = $codec->encode7in1Response([
            'humidity' => 68.5,
            'temperature' => 26.2,
            'ec' => 1650,
            'ph' => 6.4,
            'nitrogen' => 112,
            'phosphorus' => 54,
            'potassium' => 185,
        ], 1, true);

        return view('pages.iot.serial-debugger', [
            'logs' => $logs,
            'devices' => $devices,
            'validDevice' => $validDevice,
            'selectedDeviceId' => $validDevice?->id,
            'selectedStatus' => $selectedStatus,
            'selectedDirection' => $selectedDirection,
            'selectedLogId' => $request->query('log_id'),
            'schools' => $schools,
            'selectedSchoolId' => $selectedSchoolId,
            'isSuperuser' => $isSuperuser,
            'schoolName' => $context->schoolName,
            'stats' => $stats,
            'sampleNormalHex' => $sampleNormal['raw_hex'],
            'sampleCrcErrorHex' => $sampleCrcError['raw_hex'],
            'sampleTxHex' => $codec->buildReadHoldingRequest(1, 0, 7),
        ]);
    }

    public function simulate(
        Request $request,
        SchoolContextResolver $contextResolver,
        SimulateSerialFrameAction $action
    ): RedirectResponse {
        $user = $request->user();
        $context = $contextResolver->resolve($request, $user);

        $validated = $request->validate([
            'device_id' => 'required|integer|exists:devices,id',
            'scenario' => 'required|in:normal,anomaly,crc_error,timeout',
        ]);

        $device = Device::findOrFail((int) $validated['device_id']);

        if (! $context->isSuperuser && (int) $device->school_id !== (int) $context->targetSchoolId) {
            abort(403, 'Akses ditolak: Anda tidak berwenang mensimulasikan perangkat milik sekolah lain.');
        }

        if ($context->isSuperuser && $context->targetSchoolId !== null && (int) $device->school_id !== (int) $context->targetSchoolId) {
            abort(403, 'Perangkat yang dipilih tidak berada pada konteks sekolah yang aktif.');
        }

        $result = $action->execute($device, $validated['scenario'], $user?->id);

        $scenarioLabel = match ($validated['scenario']) {
            'anomaly' => 'Simulasi Anomali Sensor',
            'crc_error' => 'Simulasi CRC Error',
            'timeout' => 'Simulasi Timeout',
            default => 'Polling Normal',
        };

        return redirect()
            ->route('serial-debugger.index', array_filter([
                'school_id' => $context->isSuperuser ? $context->selectedSchoolId : null,
                'device_id' => $request->input('filter_device_id') ?: null,
                'log_id' => $result['rx']->id,
            ]))
            ->with('success', "{$scenarioLabel} untuk {$device->code} berhasil dicatat (Mode Simulasi).");
    }

    public function decode(
        Request $request,
        SchoolContextResolver $contextResolver,
        IngestManualHexFrameAction $action
    ): RedirectResponse {
        $user = $request->user();
        $context = $contextResolver->resolve($request, $user);

        $validated = $request->validate([
            'device_id' => 'required|integer|exists:devices,id',
            'raw_hex' => 'required|string|max:512',
        ]);

        $device = Device::findOrFail((int) $validated['device_id']);

        if (! $context->isSuperuser && (int) $device->school_id !== (int) $context->targetSchoolId) {
            abort(403, 'Akses ditolak: Anda tidak berwenang menguji frame untuk perangkat milik sekolah lain.');
        }

        if ($context->isSuperuser && $context->targetSchoolId !== null && (int) $device->school_id !== (int) $context->targetSchoolId) {
            abort(403, 'Perangkat yang dipilih tidak berada pada konteks sekolah yang aktif.');
        }

        $log = $action->execute($device, $validated['raw_hex'], $user?->id);

        return redirect()
            ->route('serial-debugger.index', array_filter([
                'school_id' => $context->isSuperuser ? $context->selectedSchoolId : null,
                'device_id' => $request->input('filter_device_id') ?: null,
                'log_id' => $log->id,
            ]))
            ->with('success', "Frame hex manual telah diparsing (Status: {$log->status}).");
    }

    public function clear(
        Request $request,
        SchoolContextResolver $contextResolver
    ): RedirectResponse {
        $user = $request->user();
        $context = $contextResolver->resolve($request, $user);

        $deletedCount = SerialDebugLog::query()
            ->where('provenance', SerialDebugLog::PROVENANCE_SIMULATION)
            ->when($context->targetSchoolId !== null, fn ($q) => $q->where('school_id', $context->targetSchoolId))
            ->when($request->filled('device_id'), fn ($q) => $q->where('device_id', (int) $request->input('device_id')))
            ->delete();

        return redirect()
            ->route('serial-debugger.index', array_filter([
                'school_id' => $context->isSuperuser ? $context->selectedSchoolId : null,
                'device_id' => $request->input('device_id') ?: null,
            ]))
            ->with('success', "{$deletedCount} log simulasi serial berhasil dibersihkan.");
    }
}
