<?php
/**
 * PONDY IT SOLUTIONS - Exact Certificate Design Template & Print/PDF Engine
 * Expects $certData array:
 *   - type: 'internship' | 'course'
 *   - student_name
 *   - title (role_title or course_name)
 *   - duration_text
 *   - start_date (Y-m-d)
 *   - end_date (Y-m-d)
 *   - certificate_id
 *   - description (optional custom text)
 *   - plan_type ('Free' | 'Paid')
 */

$certType = ($certData['type'] ?? 'internship') === 'course' ? 'course' : 'internship';
$certHeading = $certType === 'course' ? 'COURSE CERTIFICATE' : 'INTERNSHIP CERTIFICATE';
$certSubline = $certType === 'course'
    ? 'has successfully completed the Course at<br>Pondy IT Solutions in'
    : 'has successfully completed an Internship at<br>Pondy IT Solutions as a';

$defaultDesc = $certType === 'course'
    ? 'During the course, the candidate completed hands-on training,<br>demonstrated technical proficiency, and successfully fulfilled all program requirements.'
    : 'During the internship, the <strong>candidate</strong> worked on real-time projects,<br>demonstrated technical skills, and showed a strong willingness to learn and contribute.';

$certId = $certData['certificate_id'] ?? ($certType === 'course' ? 'PITS-CR-' . date('Y') . '-001' : 'PITS-IN-' . date('Y') . '-001');
$studentName = ucwords(trim($certData['student_name'] ?? '  '));
$programTitle = trim($certData['title'] ?? ($certType === 'course' ? 'Full Stack Web Development' : 'Software Development Intern'));
$durationText = trim($certData['duration_text'] ?? '3 Months');
$startFmt = !empty($certData['start_date']) ? date('d M Y', strtotime($certData['start_date'])) : '01 Jun ' . date('Y');
$endFmt = !empty($certData['end_date']) ? date('d M Y', strtotime($certData['end_date'])) : '31 Aug ' . date('Y');
$descHtml = !empty($certData['description']) ? nl2br(e($certData['description'])) : $defaultDesc;
$verifyUrl = 'https://verify.pondyitsolutions.com/?id=' . urlencode($certId);
$sigDataUri = getCertificateSignatureDataUri($db ?? getDBConnection());
?>

<style>
.cert-preview-viewport {
    width: 100%;
    overflow-x: auto;
    padding: 16px;
    background: #eef2f7;
    border-radius: 14px;
    border: 1px solid #dce3ec;
    display: flex;
    justify-content: center;
}

.pits-cert-canvas {
    width: 1122px;
    min-width: 1122px;
    height: 794px;
    background: #ffffff;
    position: relative;
    overflow: hidden;
    border: 3px solid #092B50;
    box-shadow: 0 18px 42px rgba(9, 43, 80, 0.14);
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    color: #1e293b;
    box-sizing: border-box;
    padding: 36px 56px 32px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: space-between;
    user-select: text;
}

.pits-cert-corner-tl {
    position: absolute;
    top: 0;
    left: 0;
    width: 155px;
    height: 155px;
    pointer-events: none;
    z-index: 1;
    background: linear-gradient(135deg, #092B50 0%, #092B50 32%, #d4af37 32%, #f3d478 37%, #b8860b 41%, transparent 41%);
}

.pits-cert-corner-br {
    position: absolute;
    bottom: 0;
    right: 0;
    width: 155px;
    height: 155px;
    pointer-events: none;
    z-index: 1;
    background: linear-gradient(315deg, #092B50 0%, #092B50 32%, #d4af37 32%, #f3d478 37%, #b8860b 41%, transparent 41%);
}

.pits-cert-watermark {
    position: absolute;
    right: -24px;
    top: 52%;
    transform: translateY(-50%);
    width: 340px;
    height: 340px;
    opacity: 0.055;
    pointer-events: none;
    z-index: 0;
}

.pits-cert-content {
    position: relative;
    z-index: 2;
    width: 100%;
    height: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: flex-start;
    text-align: center;
}

.pits-cert-brand {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 14px;
    margin-bottom: 4px;
}

.pits-cert-brand img {
    height: 62px;
    width: auto;
    object-fit: contain;
}

.pits-cert-brand-text {
    text-align: left;
    line-height: 1.05;
}

.pits-cert-brand-text .main {
    font-size: 30px;
    font-weight: 800;
    color: #092B50;
    letter-spacing: 2px;
}

.pits-cert-brand-text .sub {
    font-size: 14px;
    font-weight: 600;
    color: #1e293b;
    letter-spacing: 3.5px;
    margin-top: 2px;
}

.pits-cert-title {
    font-size: 36px;
    font-weight: 800;
    color: #092B50;
    letter-spacing: 3.5px;
    text-transform: uppercase;
    margin: 4px 0 6px;
    line-height: 1.15;
}

.pits-cert-divider-wrap {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 14px;
    width: 66%;
    margin: 0 auto 4px;
}

.pits-cert-divider-line {
    flex: 1;
    height: 1.5px;
    background: linear-gradient(90deg, transparent, #c99a2e, transparent);
}

.pits-cert-certify-label {
    font-size: 18px;
    color: #334155;
    font-weight: 500;
    margin-bottom: 4px;
}

.pits-cert-recipient {
    font-family: Georgia, 'Times New Roman', Times, serif;
    font-size: 46px;
    font-weight: 700;
    color: #092B50;
    line-height: 1.15;
    padding: 0 36px 8px;
    border-bottom: 1.5px solid #d4af37;
    display: inline-block;
    min-width: 420px;
    margin-bottom: 10px;
}

.pits-cert-subline {
    font-size: 18px;
    color: #1e293b;
    line-height: 1.45;
    margin-bottom: 12px;
}

.pits-cert-ribbon-row {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 14px;
    margin: 2px 0 14px;
}

.pits-cert-ribbon {
    display: inline-flex;
    align-items: stretch;
    justify-content: center;
    min-width: 440px;
}

.pits-cert-ribbon-cap-left {
    width: 18px;
    display: flex;
    flex-direction: column;
}

.pits-cert-ribbon-cap-left .top-tri {
    flex: 1;
    border-top: 2px solid #d4af37;
    background: linear-gradient(to top right, transparent 46%, #d4af37 47%, #d4af37 54%, #092B50 55%);
}

.pits-cert-ribbon-cap-left .bot-tri {
    flex: 1;
    border-bottom: 2px solid #d4af37;
    background: linear-gradient(to bottom right, transparent 46%, #d4af37 47%, #d4af37 54%, #092B50 55%);
}

.pits-cert-ribbon-body {
    flex: 1;
    background: #092B50;
    color: #ffffff;
    border-top: 2px solid #d4af37;
    border-bottom: 2px solid #d4af37;
    padding: 10px 36px;
    font-size: 22px;
    font-weight: 700;
    letter-spacing: 0.4px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.pits-cert-ribbon-cap-right {
    width: 18px;
    display: flex;
    flex-direction: column;
}

.pits-cert-ribbon-cap-right .top-tri {
    flex: 1;
    border-top: 2px solid #d4af37;
    background: linear-gradient(to top left, transparent 46%, #d4af37 47%, #d4af37 54%, #092B50 55%);
}

.pits-cert-ribbon-cap-right .bot-tri {
    flex: 1;
    border-bottom: 2px solid #d4af37;
    background: linear-gradient(to bottom left, transparent 46%, #d4af37 47%, #d4af37 54%, #092B50 55%);
}

.pits-cert-meta-row {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 24px;
    font-size: 16px;
    color: #1e293b;
    margin-bottom: 10px;
}

.pits-cert-meta-item {
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.pits-cert-meta-sep {
    width: 1.5px;
    height: 22px;
    background: #d4af37;
}

.pits-cert-desc {
    font-size: 15px;
    font-style: italic;
    color: #334155;
    line-height: 1.5;
    max-width: 780px;
    margin: 0 auto 8px;
}

.pits-cert-footer {
    width: 100%;
    display: grid;
    grid-template-columns: 1fr auto 1fr;
    align-items: end;
    gap: 24px;
    padding-top: 6px;
    margin-top: auto;
}

.pits-cert-footer-left {
    display: flex;
    align-items: center;
    gap: 14px;
    text-align: left;
}

.pits-cert-qr-box {
    width: 82px;
    height: 82px;
    padding: 4px;
    border: 1px solid #cbd5e1;
    background: #ffffff;
    display: flex;
    align-items: center;
    justify-content: center;
}

.pits-cert-vdivider {
    width: 1.5px;
    height: 70px;
    background: #d4af37;
}

.pits-cert-id-meta {
    font-size: 13.5px;
    line-height: 1.45;
    color: #1e293b;
}

.pits-cert-footer-center {
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: -14px;
}

.pits-cert-footer-right {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 16px;
    text-align: center;
    padding-right: 78px;
}

.pits-cert-sign-block {
    min-width: 210px;
}

.pits-cert-sign-title {
    font-size: 15px;
    font-weight: 700;
    color: #092B50;
    margin-top: 2px;
}

.pits-cert-sign-org {
    font-size: 13.5px;
    color: #334155;
}
</style>

<div class="cert-preview-viewport">
    <div class="pits-cert-canvas" id="certificatePrintableCanvas">
        <!-- Top-Left & Bottom-Right Geometric Navy & Gold Corners -->
        <div class="pits-cert-corner-tl"></div>
        <div class="pits-cert-corner-br"></div>

        <div class="pits-cert-content">
            <!-- Header Brand -->
            <div>
                <div class="pits-cert-brand">
                    <img src="<?= getBaseUrl() ?>assets/images/cert-logo-hd.png" alt="Pondy IT Solutions" style="height: 82px; width: auto; image-rendering: -webkit-optimize-contrast;" onerror="this.style.display='none'">
                </div>

                <div class="pits-cert-title" id="certTitleDisplay"><?= e($certHeading) ?></div>

                <!-- Gold Divider with Star Laurel -->
                <div class="pits-cert-divider-wrap">
                    <div class="pits-cert-divider-line"></div>
                    <svg width="46" height="30" viewBox="0 0 46 30" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M12 24C7 20 6 12 10 6C11 11 13 15 16 19C14 21 13 23 12 24Z" fill="#c99a2e"/>
                        <path d="M34 24C39 20 40 12 36 6C35 11 33 15 30 19C32 21 33 23 34 24Z" fill="#c99a2e"/>
                        <polygon points="23,5 25.4,11.2 32,11.5 26.8,15.5 28.6,22 23,18.2 17.4,22 19.2,15.5 14,11.5 20.6,11.2" fill="#d4af37"/>
                    </svg>
                    <div class="pits-cert-divider-line"></div>
                </div>
            </div>

            <!-- Main Body -->
            <div>
                <div class="pits-cert-certify-label">This is to certify that</div>
                <div class="pits-cert-recipient" id="certRecipientDisplay"><?= e($studentName) ?></div>
                <div class="pits-cert-subline" id="certSublineDisplay"><?= $certSubline ?></div>

                <!-- Navy & Gold Ribbon with Laurels -->
                <div class="pits-cert-ribbon-row">
                    <!-- Left Laurel -->
                    <svg width="36" height="58" viewBox="0 0 36 58" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M26 52C12 42 8 24 18 6" stroke="#b8860b" stroke-width="2" stroke-linecap="round"/>
                        <ellipse cx="14" cy="42" rx="6" ry="3" transform="rotate(-35 14 42)" fill="#d4af37"/>
                        <ellipse cx="10" cy="31" rx="6" ry="3" transform="rotate(-15 10 31)" fill="#d4af37"/>
                        <ellipse cx="11" cy="20" rx="6" ry="3" transform="rotate(15 11 20)" fill="#d4af37"/>
                        <ellipse cx="16" cy="11" rx="5" ry="2.8" transform="rotate(35 16 11)" fill="#d4af37"/>
                    </svg>

                    <div class="pits-cert-ribbon">
                        <div class="pits-cert-ribbon-cap-left">
                            <div class="top-tri"></div>
                            <div class="bot-tri"></div>
                        </div>
                        <div class="pits-cert-ribbon-body">
                            <span id="certProgramDisplay"><?= e($programTitle) ?></span>
                        </div>
                        <div class="pits-cert-ribbon-cap-right">
                            <div class="top-tri"></div>
                            <div class="bot-tri"></div>
                        </div>
                    </div>

                    <!-- Right Laurel -->
                    <svg width="36" height="58" viewBox="0 0 36 58" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M10 52C24 42 28 24 18 6" stroke="#b8860b" stroke-width="2" stroke-linecap="round"/>
                        <ellipse cx="22" cy="42" rx="6" ry="3" transform="rotate(35 22 42)" fill="#d4af37"/>
                        <ellipse cx="26" cy="31" rx="6" ry="3" transform="rotate(15 26 31)" fill="#d4af37"/>
                        <ellipse cx="25" cy="20" rx="6" ry="3" transform="rotate(-15 25 20)" fill="#d4af37"/>
                        <ellipse cx="20" cy="11" rx="5" ry="2.8" transform="rotate(-35 20 11)" fill="#d4af37"/>
                    </svg>
                </div>

                <!-- Duration & Date Row -->
                <div class="pits-cert-meta-row">
                    <div class="pits-cert-meta-item">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#c99a2e" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                            <line x1="16" y1="2" x2="16" y2="6"></line>
                            <line x1="8" y1="2" x2="8" y2="6"></line>
                            <line x1="3" y1="10" x2="21" y2="10"></line>
                        </svg>
                        <span>Duration: <strong id="certDurationDisplay"><?= e($durationText) ?></strong></span>
                    </div>
                    <div class="pits-cert-meta-sep"></div>
                    <div class="pits-cert-meta-item">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#c99a2e" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                            <line x1="16" y1="2" x2="16" y2="6"></line>
                            <line x1="8" y1="2" x2="8" y2="6"></line>
                            <line x1="3" y1="10" x2="21" y2="10"></line>
                        </svg>
                        <span>From: <strong id="certDatesDisplay"><?= e($startFmt) ?> – To: <?= e($endFmt) ?></strong></span>
                    </div>
                </div>

                <!-- Description -->
                <div class="pits-cert-desc" id="certDescDisplay"><?= $descHtml ?></div>
            </div>

            <!-- Footer Row -->
            <div class="pits-cert-footer">
                <!-- Left: QR Code + Certificate ID -->
                <div class="pits-cert-footer-left">
                    <div class="pits-cert-qr-box" id="certQrContainer"></div>
                    <div class="pits-cert-vdivider"></div>
                    <div class="pits-cert-id-meta">
                        <div>Certificate ID: <strong id="certIdDisplay"><?= e($certId) ?></strong></div>
                        <div class="fw-bold mt-1">Verify at</div>
                        <div>verify.pondyitsolutions.com</div>
                    </div>
                </div>

                <!-- Center: Gold Seal & Navy Ribbons -->
                <div class="pits-cert-footer-center">
                    <div style="position: relative; width: 110px; height: 122px;">
                        <svg width="110" height="122" viewBox="0 0 110 122" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <!-- Ribbon Tails -->
                            <polygon points="36,78 22,118 37,108 48,118 54,84" fill="#092B50"/>
                            <polygon points="74,78 88,118 73,108 62,118 56,84" fill="#092B50"/>
                            <!-- Outer Gold Seal -->
                            <circle cx="55" cy="48" r="40" fill="url(#sealGoldOuter)" stroke="#b8860b" stroke-width="2"/>
                            <circle cx="55" cy="48" r="33" fill="url(#sealGoldInner)" stroke="#9a6b10" stroke-width="1.2"/>
                            <defs>
                                <radialGradient id="sealGoldOuter" cx="50%" cy="40%" r="60%">
                                    <stop offset="0%" stop-color="#f8e18e"/>
                                    <stop offset="65%" stop-color="#d4af37"/>
                                    <stop offset="100%" stop-color="#9e7216"/>
                                </radialGradient>
                                <radialGradient id="sealGoldInner" cx="45%" cy="35%" r="65%">
                                    <stop offset="0%" stop-color="#fff0b3"/>
                                    <stop offset="70%" stop-color="#e0b843"/>
                                    <stop offset="100%" stop-color="#b8860b"/>
                                </radialGradient>
                            </defs>
                        </svg>
                        <img src="<?= getBaseUrl() ?>assets/images/seal-logo.jpg" alt="Pondy IT Solutions" style="position: absolute; top: 24px; left: 50%; transform: translateX(-50%); width: 46px; height: 46px; object-fit: contain; mix-blend-mode: multiply;">
                    </div>
                </div>

                <!-- Right: Signature -->
                <div class="pits-cert-footer-right">
                    <div class="pits-cert-vdivider"></div>
                    <div class="pits-cert-sign-block">
                        <?php if (!empty($sigDataUri)): ?>
                            <img src="<?= $sigDataUri ?>" alt="Authorized Signatory Signature" style="max-height: 54px; max-width: 190px; width: auto; object-fit: contain; display: block; margin: 0 auto 2px;">
                        <?php else: ?>
                            <svg width="140" height="44" viewBox="0 0 140 44" fill="none" xmlns="http://www.w3.org/2000/svg" style="margin-bottom: -4px;">
                                <path d="M18 32C28 10 48 6 42 26C38 38 56 14 68 18C76 21 68 33 80 28C92 23 108 18 124 22" stroke="#1e293b" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        <?php endif; ?>
                        <div class="pits-cert-sign-title">Authorized Signatory</div>
                        <div class="pits-cert-sign-org">Pondy IT Solutions</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- QR Code Library (CDN with clean deterministic fallback) -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
function renderCertificateQR(certId) {
    const container = document.getElementById('certQrContainer');
    if (!container) return;
    container.innerHTML = '';
    const verifyUrl = 'https://verify.pondyitsolutions.com/?id=' + encodeURIComponent(certId || 'PITS-CERT');

    if (typeof QRCode !== 'undefined') {
        try {
            new QRCode(container, {
                text: verifyUrl,
                width: 72,
                height: 72,
                colorDark: '#092B50',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.M
            });
            return;
        } catch (e) {}
    }

    // Offline deterministic SVG QR pattern fallback
    let seed = 0;
    for (let i = 0; i < verifyUrl.length; i++) {
        seed = ((seed << 5) - seed + verifyUrl.charCodeAt(i)) | 0;
    }
    const size = 21;
    let rects = '';
    for (let y = 0; y < size; y++) {
        for (let x = 0; x < size; x++) {
            const inTL = x < 7 && y < 7;
            const inTR = x >= size - 7 && y < 7;
            const inBL = x < 7 && y >= size - 7;
            let fill = false;
            if (inTL || inTR || inBL) {
                const lx = inTR ? x - (size - 7) : x;
                const ly = inBL ? y - (size - 7) : y;
                fill = (lx === 0 || lx === 6 || ly === 0 || ly === 6 || (lx >= 2 && lx <= 4 && ly >= 2 && ly <= 4));
            } else {
                const hash = Math.abs((seed ^ (x * 73856093) ^ (y * 19349663)) % 11);
                fill = hash < 5;
            }
            if (fill) {
                rects += `<rect x="${x}" y="${y}" width="1" height="1" fill="#092B50"/>`;
            }
        }
    }
    container.innerHTML = `<svg viewBox="0 0 ${size} ${size}" width="72" height="72" shape-rendering="crispEdges">${rects}</svg>`;
}

function printCertificateA4() {
    const canvas = document.getElementById('certificatePrintableCanvas');
    if (!canvas) return;

    let iframe = document.getElementById('certPrintFrame');
    if (iframe) iframe.remove();

    iframe = document.createElement('iframe');
    iframe.id = 'certPrintFrame';
    iframe.style.position = 'fixed';
    iframe.style.top = '-9999px';
    iframe.style.left = '-9999px';
    iframe.style.width = '1200px';
    iframe.style.height = '900px';
    iframe.style.border = 'none';
    document.body.appendChild(iframe);

    const certId = (document.getElementById('certIdDisplay') ? document.getElementById('certIdDisplay').textContent.trim() : 'Certificate');
    const styleBlocks = Array.from(document.querySelectorAll('style')).map(s => s.outerHTML).join('\n');

    const doc = iframe.contentWindow.document;
    doc.open();
    doc.write('<!DOCTYPE html><html><head><meta charset="utf-8">' +
        '<title>' + certId + ' - Pondy IT Solutions</title>' +
        styleBlocks +
        '<style>' +
        '@page { size: A4 landscape; margin: 0; } ' +
        'html, body { margin: 0 !important; padding: 0 !important; background: #ffffff !important; width: 297mm; height: 210mm; overflow: hidden; } ' +
        '.pits-cert-canvas { width: 297mm !important; min-width: 297mm !important; height: 210mm !important; box-shadow: none !important; margin: 0 !important; } ' +
        '* { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; } ' +
        '</style></head><body>' +
        canvas.outerHTML +
        '</body></html>'
    );
    doc.close();

    setTimeout(function() {
        iframe.contentWindow.focus();
        iframe.contentWindow.print();
        setTimeout(function() { if (iframe) iframe.remove(); }, 2000);
    }, 350);
}

function downloadCertificatePDF() {
    const canvas = document.getElementById('certificatePrintableCanvas');
    if (!canvas) return;

    const certId = (document.getElementById('certIdDisplay') ? document.getElementById('certIdDisplay').textContent.trim() : 'Certificate');
    const recipient = (document.getElementById('certRecipientDisplay') ? document.getElementById('certRecipientDisplay').textContent.trim() : 'Student');
    const filename = certId + '_' + recipient.replace(/[^a-zA-Z0-9_-]/g, '_') + '.pdf';

    const btn = document.getElementById('btnDownloadCertPdf');
    let origHtml = '';
    if (btn) {
        origHtml = btn.innerHTML;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Generating PDF...';
        btn.disabled = true;
    }

    const wrapper = document.createElement('div');
    wrapper.style.width = '1123px';
    wrapper.style.height = '794px';
    wrapper.style.margin = '0';
    wrapper.style.padding = '0';
    wrapper.style.backgroundColor = '#092B50';
    wrapper.innerHTML = canvas.outerHTML;
    const innerCanvas = wrapper.firstElementChild;
    if (innerCanvas) {
        innerCanvas.style.boxShadow = 'none';
        innerCanvas.style.width = '100%';
        innerCanvas.style.minWidth = '100%';
        innerCanvas.style.height = '100%';
        innerCanvas.style.margin = '0';
    }

    if (typeof html2pdf !== 'undefined') {
        const opt = {
            margin:       [0, 0, 0, 0],
            filename:     filename,
            image:        { type: 'jpeg', quality: 0.98 },
            html2canvas:  { scale: 3, scrollY: 0, scrollX: 0, useCORS: true, logging: false },
            jsPDF:        { unit: 'mm', format: 'a4', orientation: 'landscape' }
        };
        html2pdf().set(opt).from(wrapper).save().then(function() {
            if (btn) {
                btn.innerHTML = origHtml;
                btn.disabled = false;
                if (typeof lucide !== 'undefined') lucide.createIcons();
            }
        }).catch(function(err) {
            console.error('Certificate PDF error:', err);
            if (btn) {
                btn.innerHTML = origHtml;
                btn.disabled = false;
                if (typeof lucide !== 'undefined') lucide.createIcons();
            }
            printCertificateA4();
        });
    } else {
        if (btn) {
            btn.innerHTML = origHtml;
            btn.disabled = false;
        }
        printCertificateA4();
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const idEl = document.getElementById('certIdDisplay');
    renderCertificateQR(idEl ? idEl.textContent.trim() : '<?= e($certId) ?>');
});
</script>
