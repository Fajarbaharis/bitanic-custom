<?php

namespace App\Http\Controllers\Admin;

use App\Actions\User\BulkImportUsersAction;
use App\Http\Controllers\Controller;
use App\Services\Auth\InitialPasswordGenerator;
use App\Services\Excel\ExcelTemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class UserImportController extends Controller
{
    /**
     * Download the official Bitanic Excel (.xlsx) template for importing students or teachers.
     */
    public function template(Request $request, ExcelTemplateService $excelService): BinaryFileResponse
    {
        $type = strtolower((string) $request->query('type', 'siswa'));

        if ($type === 'guru') {
            $filePath = $excelService->generateTeacherTemplate();
            $filename = 'template_import_guru_bitanic.xlsx';
        } else {
            $filePath = $excelService->generateStudentTemplate();
            $filename = 'template_import_siswa_bitanic.xlsx';
        }

        return response()->download($filePath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function preview(Request $request, BulkImportUsersAction $action): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->isSuperuser() && ! $user->isSchoolAdmin())) {
            abort(403, 'Akses ditolak: Hanya administrator yang berwenang mengimpor akun pengguna.');
        }

        if (! $user->isSuperuser() && ! $user->effectiveSchoolId()) {
            abort(403, 'Akses impor pengguna memerlukan asosiasi sekolah yang valid.');
        }

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:10240'],
            'school_id' => ['nullable', 'integer', 'exists:schools,id'],
            'default_role' => ['nullable', 'string', 'in:siswa,guru'],
        ]);

        $targetSchoolId = ($user && ! $user->isSuperuser())
            ? $user->effectiveSchoolId()
            : ($request->input('school_id') ? (int) $request->input('school_id') : $user?->school_id);

        $defaultRole = $validated['default_role'] ?? null;

        try {
            $result = $action->preview($validated['file'], $targetSchoolId, $defaultRole);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages(['file' => 'Berkas tidak dapat dibaca. Pastikan berkas Excel (.xlsx) memiliki baris header dan format yang valid.']);
        }

        return response()->json($result);
    }

    public function execute(Request $request, BulkImportUsersAction $action): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->isSuperuser() && ! $user->isSchoolAdmin())) {
            abort(403, 'Akses ditolak: Hanya administrator yang berwenang mengimpor akun pengguna.');
        }

        if (! $user->isSuperuser() && ! $user->effectiveSchoolId()) {
            abort(403, 'Akses impor pengguna memerlukan asosiasi sekolah yang valid.');
        }

        $validated = $request->validate([
            'school_id' => ['nullable', 'integer', 'exists:schools,id'],
            'default_role' => ['nullable', 'string', 'in:siswa,guru'],
            'rows' => ['required', 'array', 'min:1', 'max:500'],
            'rows.*.name' => ['required', 'string', 'max:255'],
            'rows.*.email' => ['required', 'email', 'max:255'],
            'rows.*.role' => ['nullable', 'in:siswa,guru'],
            'rows.*.identifier_number' => ['nullable', 'string', 'max:100'],
            'rows.*.phone' => ['nullable', 'string', 'max:50'],
            'rows.*.class_grade' => ['nullable', 'string', 'max:100'],
            'rows.*.group_name' => ['nullable', 'string', 'max:100'],
            'rows.*.assigned_kit' => ['nullable', 'string', 'max:100'],
        ]);

        $targetSchoolId = ($user && ! $user->isSuperuser())
            ? $user->effectiveSchoolId()
            : ($request->input('school_id') ? (int) $request->input('school_id') : $user?->school_id);

        $defaultRole = $validated['default_role'] ?? null;

        $rows = array_map(function ($row) use ($defaultRole) {
            if (empty($row['role']) && $defaultRole) {
                $row['role'] = $defaultRole;
            }

            return $row;
        }, $validated['rows']);

        $result = $action->execute($rows, $targetSchoolId, $user);

        $credentials = $result['created_credentials'] ?? [];
        if (! empty($credentials)) {
            $result['credentials_download_url'] = InitialPasswordGenerator::issueOneTimeDownloadUrl((int) $user->id, $credentials);
        } else {
            $result['credentials_download_url'] = null;
        }

        return response()->json($result);
    }

    /**
     * Download one-time .xlsx export of newly imported initial credentials.
     */
    public function downloadCredentials(Request $request, string $token, ExcelTemplateService $excelService): BinaryFileResponse
    {
        $user = $request->user();
        if (! $user || (! $user->isSuperuser() && ! $user->isSchoolAdmin())) {
            abort(403, 'Akses ditolak: Hanya administrator yang berwenang mengunduh kredensial awal.');
        }

        $credentials = InitialPasswordGenerator::consumeOneTimeCredentials($token, (int) $user->id);

        if (empty($credentials)) {
            abort(404, 'Tautan unduhan kredensial tidak ditemukan atau sudah digunakan/kedaluwarsa.');
        }

        $filePath = $excelService->generateInitialCredentialsExport($credentials);
        $filename = 'kredensial_awal_bitanic_'.now('Asia/Jakarta')->format('Ymd_His').'.xlsx';

        return response()->download($filePath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }
}
