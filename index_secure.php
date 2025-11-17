<?php
declare(strict_types=1);

require_once __DIR__ . '/secure_bootstrap.php';

try {
    $schools = load_school_directory();
} catch (Throwable $e) {
    http_response_code(500);
    echo '<h1>Terjadi Kesalahan</h1><p>' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>';
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Peserta Bebras Challenge 2025 (Versi Aman)</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<h1>Daftar Peserta Bebras Challenge 2025</h1>

<div class="school-list">
    <?php foreach ($schools as $schoolIndex => $school): ?>
        <?php
        $schoolName = htmlspecialchars($school['display_name'], ENT_QUOTES, 'UTF-8');
        $pendampingList = $school['pendamping_list'];
        ?>
        <div class="school-item">
            <h3><?= $schoolName ?></h3>
            <ul class="pendamping-list">
                <?php foreach ($pendampingList as $pendampingIndex => $pendamping): ?>
                    <?php
                    $pendampingName = htmlspecialchars($pendamping['name'], ENT_QUOTES, 'UTF-8');
                    $schoolIdxJson = json_encode($schoolIndex, JSON_UNESCAPED_UNICODE);
                    $pendampingIdxJson = json_encode($pendampingIndex, JSON_UNESCAPED_UNICODE);
                    $pendampingNameJson = json_encode($pendamping['name'], JSON_UNESCAPED_UNICODE);
                    $schoolNameJson = json_encode($school['display_name'], JSON_UNESCAPED_UNICODE);
                    ?>
                    <li>
                        <strong>Pendamping:</strong> <?= $pendampingName ?>
                        <button class="download-btn"
                                onclick='openModal(<?= $schoolIdxJson ?>, <?= $pendampingIdxJson ?>, <?= $pendampingNameJson ?>, <?= $schoolNameJson ?>)'>
                            Download PDF
                        </button>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endforeach; ?>
</div>

<div id="secureModal" class="modal" aria-hidden="true">
    <div class="modal-content">
        <button type="button" class="close" aria-label="Tutup" onclick="closeModal()">&times;</button>
        <h3>Verifikasi Unduhan</h3>
        <p id="modal-school-name"></p>
        <p id="modal-pendamping-name"></p>
        <p>Masukkan 4 digit terakhir nomor telepon pendamping untuk mengunduh PDF.</p>
        <form id="verificationForm" novalidate>
            <input type="hidden" id="schoolId" name="school_id">
            <input type="hidden" id="pendampingId" name="pendamping_id">
            <label for="verificationCode">Kode Verifikasi (4 Digit):</label>
            <input type="text" id="verificationCode" name="verification_code" placeholder="XXXX" maxlength="4" inputmode="numeric" required>
            <div id="errorMessage" class="error-message" role="alert"></div>
            <button type="submit">Verifikasi dan Unduh</button>
        </form>
    </div>
</div>

<script>
    const modalElement = document.getElementById('secureModal');
    const schoolField = document.getElementById('schoolId');
    const pendampingField = document.getElementById('pendampingId');
    const codeField = document.getElementById('verificationCode');
    const errorMessage = document.getElementById('errorMessage');

    function openModal(schoolIndex, pendampingIndex, pendampingName, schoolName) {
        schoolField.value = schoolIndex;
        pendampingField.value = pendampingIndex;
        document.getElementById('modal-pendamping-name').textContent = 'Pendamping: ' + pendampingName;
        document.getElementById('modal-school-name').textContent = 'Sekolah: ' + schoolName;
        codeField.value = '';
        errorMessage.textContent = '';
        modalElement.style.display = 'block';
        modalElement.setAttribute('aria-hidden', 'false');
        codeField.focus();
    }

    function closeModal() {
        modalElement.style.display = 'none';
        modalElement.setAttribute('aria-hidden', 'true');
    }

    window.addEventListener('click', function (event) {
        if (event.target === modalElement) {
            closeModal();
        }
    });

    document.getElementById('verificationForm').addEventListener('submit', async function (event) {
        event.preventDefault();
        const codeInput = codeField.value.trim();

        if (!/^\d{4}$/.test(codeInput)) {
            errorMessage.textContent = 'Kode harus berupa 4 digit angka.';
            return;
        }

        errorMessage.textContent = 'Memverifikasi...';

        try {
            const response = await fetch('download.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    school_id: Number(schoolField.value),
                    pendamping_id: Number(pendampingField.value),
                    verification_code: codeInput
                })
            });

            const payload = await response.json();

            if (!response.ok) {
                errorMessage.textContent = payload.message || 'Verifikasi gagal.';
                return;
            }

            const downloadUrl = `download.php?token=${encodeURIComponent(payload.download_token)}&sig=${encodeURIComponent(payload.signature)}`;

            const link = document.createElement('a');
            link.href = downloadUrl;
            link.rel = 'noopener';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);

            closeModal();
        } catch (err) {
            console.error(err);
            errorMessage.textContent = 'Terjadi kesalahan jaringan. Coba lagi.';
        }
    });
</script>

</body>
</html>

