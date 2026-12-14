@push('scripts')
<script>
    window.bitanicStickerDefaults = @js($trainerKitConfig);

    window.bitanicPrintQrSticker = function (serial, model, qrDataUrl, customConfig = null, revision = null) {
        if (!qrDataUrl) return;
        const cfg = Object.assign({}, window.bitanicStickerDefaults || {}, customConfig || {});
        const layout = cfg.sticker_layout === 'compact' ? 'compact' : 'landscape';
        const accent = /^#[0-9A-Fa-f]{6}$/.test(cfg.sticker_accent_color || '') ? cfg.sticker_accent_color : '#0c3c26';
        const sizeMap = {
            '70x45': { w: '70mm', h: '45mm' },
            '85x54': { w: '85mm', h: '54mm' },
            '100x60': { w: '100mm', h: '60mm' },
        };
        const dims = sizeMap[cfg.sticker_size] || sizeMap['85x54'];
        const esc = (s) => String(s ?? '').replace(/[&<>'"]/g, (c) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;',
        }[c]));

        const safeSerial = esc(serial);
        const safeModel = esc(model);
        const safeRev = esc(revision || cfg.hardware_revision || 'rev2.0');
        const safeTitle = esc(cfg.sticker_header_title || 'BITANIC TRAINER KIT');
        const safeBadge = esc(cfg.sticker_header_badge || '');
        const safeFooter = esc(cfg.sticker_footer_text || '');
        const showSpecs = Boolean(cfg.sticker_show_specs);

        const specRows = [
            { label: 'Sensor', val: cfg.sticker_spec_sensor },
            { label: 'Komunikasi', val: cfg.sticker_spec_comm },
            { label: 'Aktuator', val: cfg.sticker_spec_actuator },
            { label: 'Daya', val: cfg.sticker_spec_power },
        ].filter((r) => String(r.val || '').trim() !== '');

        const specsHtml = showSpecs && specRows.length > 0
            ? `<div class="specs">${specRows.map((r) => `<div class="spec-row"><span class="spec-k">${esc(r.label)}</span><span class="spec-v">${esc(r.val)}</span></div>`).join('')}</div>`
            : '';

        const bodyHtml = layout === 'compact'
            ? `
                <div class="sticker sticker-compact">
                    <div class="hdr" style="background:${accent};">
                        <span class="hdr-title">${safeTitle}</span>
                        ${safeBadge ? `<span class="hdr-badge">${safeBadge}</span>` : ''}
                    </div>
                    <div class="compact-body">
                        <div class="qr-box"><img src="${esc(qrDataUrl)}" alt="QR ${safeSerial}" /></div>
                        <div class="serial">${safeSerial}</div>
                        <div class="model">${safeModel} · ${safeRev}</div>
                        ${specsHtml}
                    </div>
                    ${safeFooter ? `<div class="ftr" style="border-top-color:${accent}22;color:${accent};">${safeFooter}</div>` : ''}
                </div>
            `
            : `
                <div class="sticker sticker-landscape" style="width:${dims.w};min-height:${dims.h};">
                    <div class="hdr" style="background:${accent};">
                        <span class="hdr-title">${safeTitle}</span>
                        ${safeBadge ? `<span class="hdr-badge">${safeBadge}</span>` : ''}
                    </div>
                    <div class="main">
                        <div class="qr-col">
                            <div class="qr-box"><img src="${esc(qrDataUrl)}" alt="QR ${safeSerial}" /></div>
                        </div>
                        <div class="info-col">
                            <div class="serial">${safeSerial}</div>
                            <div class="model">${safeModel} · <span class="mono">${safeRev}</span></div>
                            ${specsHtml}
                        </div>
                    </div>
                    ${safeFooter ? `<div class="ftr" style="border-top-color:${accent}22;color:${accent};">${safeFooter}</div>` : ''}
                </div>
            `;

        const w = window.open('', '_blank', 'width=560,height=480');
        if (!w) return;
        w.document.write(`<!DOCTYPE html><html><head><title>Stiker QR ${safeSerial}</title><style>
            * { box-sizing: border-box; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            body { font-family: Inter, system-ui, -apple-system, sans-serif; margin: 0; padding: 20px; display: flex; justify-content: center; align-items: flex-start; background: #f1f5f9; }
            .sticker { background: #ffffff; border: 1.5px solid ${accent}; border-radius: 8px; overflow: hidden; display: flex; flex-direction: column; box-shadow: 0 2px 8px rgba(15,23,42,.08); }
            .sticker-compact { width: 64mm; }
            .hdr { color: #ffffff; padding: 5px 9px; display: flex; align-items: center; justify-content: space-between; gap: 6px; }
            .hdr-title { font-size: 9px; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; }
            .hdr-badge { font-size: 7.5px; font-weight: 700; background: rgba(255,255,255,0.18); padding: 1.5px 5px; border-radius: 99px; white-space: nowrap; }
            .main { display: flex; align-items: center; gap: 8px; padding: 8px 9px; flex: 1; }
            .qr-col { flex-shrink: 0; }
            .qr-box { background: #ffffff; padding: 4px; border: 1px solid #e2e8f0; border-radius: 6px; display: inline-flex; }
            .sticker-landscape .qr-box img { width: 26mm; height: 26mm; display: block; }
            .sticker-compact .compact-body { padding: 8px 10px; text-align: center; display: flex; flex-direction: column; align-items: center; gap: 4px; }
            .sticker-compact .qr-box img { width: 32mm; height: 32mm; display: block; }
            .info-col { flex: 1; min-width: 0; }
            .serial { font-family: 'JetBrains Mono', ui-monospace, monospace; font-size: 9.5px; font-weight: 800; color: #0f172a; word-break: break-all; line-height: 1.25; }
            .model { font-size: 7.5px; font-weight: 600; color: #475569; margin-top: 2px; }
            .mono { font-family: ui-monospace, monospace; }
            .specs { margin-top: 5px; border-top: 1px solid #e2e8f0; padding-top: 4px; display: flex; flex-direction: column; gap: 2px; width: 100%; text-align: left; }
            .spec-row { display: flex; justify-content: space-between; gap: 6px; font-size: 7px; line-height: 1.3; }
            .spec-k { color: #64748b; font-weight: 600; flex-shrink: 0; }
            .spec-v { color: #0f172a; font-weight: 600; text-align: right; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
            .ftr { background: #f8fafc; border-top: 1px solid #e2e8f0; padding: 3.5px 9px; font-size: 6.8px; font-weight: 700; text-align: center; letter-spacing: 0.01em; }
            @media print {
                body { background: #ffffff; padding: 0; }
                .sticker { box-shadow: none; }
            }
        </style></head><body>${bodyHtml}<script>window.onload = () => { window.print(); };<\/script></body></html>`);
        w.document.close();
    };

    window.bitanicDownloadQrStickerPng = function (serial, model, qrDataUrl, customConfig = null, revision = null) {
        if (!qrDataUrl) return;
        const cfg = Object.assign({}, window.bitanicStickerDefaults || {}, customConfig || {});
        const accent = /^#[0-9A-Fa-f]{6}$/.test(cfg.sticker_accent_color || '') ? cfg.sticker_accent_color : '#0c3c26';
        const rev = revision || cfg.hardware_revision || 'rev2.0';

        const img = new Image();
        img.onload = () => {
            const canvas = document.createElement('canvas');
            const ctx = canvas.getContext('2d');
            const w = 850;
            const h = 540;
            canvas.width = w;
            canvas.height = h;

            // Card background & border
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, w, h);
            ctx.strokeStyle = accent;
            ctx.lineWidth = 6;
            ctx.strokeRect(3, 3, w - 6, h - 6);

            // Header bar
            ctx.fillStyle = accent;
            ctx.fillRect(0, 0, w, 74);
            ctx.fillStyle = '#ffffff';
            ctx.font = 'bold 24px system-ui, sans-serif';
            ctx.fillText((cfg.sticker_header_title || 'BITANIC TRAINER KIT').toUpperCase(), 26, 46);
            if (cfg.sticker_header_badge) {
                ctx.font = 'bold 18px system-ui, sans-serif';
                ctx.textAlign = 'right';
                ctx.fillText(cfg.sticker_header_badge, w - 26, 45);
                ctx.textAlign = 'left';
            }

            // QR white container + image
            ctx.fillStyle = '#ffffff';
            ctx.strokeStyle = '#cbd5e1';
            ctx.lineWidth = 2;
            ctx.fillRect(26, 102, 290, 290);
            ctx.strokeRect(26, 102, 290, 290);
            ctx.drawImage(img, 41, 117, 260, 260);

            // Right side identity & specs
            const rx = 342;
            ctx.fillStyle = '#0f172a';
            ctx.font = 'bold 26px monospace';
            ctx.fillText(String(serial || ''), rx, 138, w - rx - 26);

            ctx.fillStyle = '#475569';
            ctx.font = '600 19px system-ui, sans-serif';
            ctx.fillText(`${model || ''} · ${rev}`, rx, 172, w - rx - 26);

            if (cfg.sticker_show_specs) {
                ctx.strokeStyle = '#e2e8f0';
                ctx.lineWidth = 2;
                ctx.beginPath();
                ctx.moveTo(rx, 194);
                ctx.lineTo(w - 26, 194);
                ctx.stroke();

                const specs = [
                    ['Sensor', cfg.sticker_spec_sensor],
                    ['Komunikasi', cfg.sticker_spec_comm],
                    ['Aktuator', cfg.sticker_spec_actuator],
                    ['Daya', cfg.sticker_spec_power],
                ].filter((s) => String(s[1] || '').trim() !== '');

                let y = 230;
                specs.forEach(([k, v]) => {
                    ctx.fillStyle = '#64748b';
                    ctx.font = '600 17px system-ui, sans-serif';
                    ctx.textAlign = 'left';
                    ctx.fillText(k, rx, y);

                    ctx.fillStyle = '#0f172a';
                    ctx.font = 'bold 17px system-ui, sans-serif';
                    ctx.textAlign = 'right';
                    ctx.fillText(String(v), w - 26, y, 320);
                    y += 38;
                });
                ctx.textAlign = 'left';
            }

            // Footer bar
            if (cfg.sticker_footer_text) {
                ctx.fillStyle = '#f8fafc';
                ctx.fillRect(6, h - 58, w - 12, 52);
                ctx.strokeStyle = '#e2e8f0';
                ctx.lineWidth = 2;
                ctx.beginPath();
                ctx.moveTo(6, h - 58);
                ctx.lineTo(w - 6, h - 58);
                ctx.stroke();

                ctx.fillStyle = accent;
                ctx.font = 'bold 17px system-ui, sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText(cfg.sticker_footer_text, w / 2, h - 24, w - 40);
            }

            const a = document.createElement('a');
            a.href = canvas.toDataURL('image/png');
            a.download = `Stiker-QR-${String(serial || 'unit').replace(/\s+/g, '-')}.png`;
            a.click();
        };
        img.src = qrDataUrl;
    };
</script>
@endpush
