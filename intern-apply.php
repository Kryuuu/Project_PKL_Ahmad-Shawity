<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/timezone.php';

// Public can access? Or only logged in staff/admin? Keeping same level as before (require_login) or maybe allow public if intended.
// Based on context, this is a tool for admin/staff to input data.
require_login(); 
$pdo = get_pdo();
$timezone = app_timezone();

function safe(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$messages = [];
$errors = [];
$uploadDir = __DIR__ . '/uploads/cv';
$maxFileSize = 5 * 1024 * 1024; // 5MB

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $university = trim((string) ($_POST['university'] ?? ''));
    $major = trim((string) ($_POST['major'] ?? ''));
    
    // New Fields
    $duration = (int) ($_POST['duration'] ?? 1);
    $position = trim((string) ($_POST['position'] ?? 'IT Support'));
    
    $startDate = trim((string) ($_POST['start_date'] ?? ''));
    
    // Auto-calculate end date
    $endDate = null;
    if ($startDate !== '') {
        try {
            $dt = new DateTime($startDate, $timezone);
            $dt->modify("+$duration months");
            $endDate = $dt->format('Y-m-d');
        } catch (Exception $e) {
            $errors[] = 'Format tanggal mulai salah.';
        }
    }

    $cvType = $_POST['cv_type'] ?? 'link';
    $cvLink = trim((string) ($_POST['cv_link'] ?? ''));
    $cvValue = null;

    if ($fullName === '') {
        $errors[] = 'Nama lengkap wajib diisi.';
    }

    if ($cvType === 'link') {
        if ($cvLink === '') {
            $errors[] = 'Tautan CV wajib diisi.';
        } else {
            $cvValue = $cvLink;
        }
    } elseif ($cvType === 'upload') {
        if (!isset($_FILES['cv_file']) || $_FILES['cv_file']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Unggahan CV gagal. Coba lagi.';
        } else {
            $file = $_FILES['cv_file'];
            if ($file['size'] > $maxFileSize) {
                $errors[] = 'Ukuran CV maksimal 5MB.';
            }
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['pdf','doc','docx'], true)) {
                $errors[] = 'Format CV harus PDF/DOC/DOCX.';
            }
            if (empty($errors)) {
                if (!is_dir($uploadDir) && !mkdir($uploadDir, 0777, true)) {
                    $errors[] = 'Gagal membuat folder upload.';
                }
                if (empty($errors)) {
                    $filename = uniqid('cv_', true) . '.' . $ext;
                    $targetPath = $uploadDir . '/' . $filename;
                    $targetUrl = 'uploads/cv/' . $filename;
                    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                        $cvValue = $targetUrl;
                    } else {
                        $errors[] = 'Gagal menyimpan file CV.';
                    }
                }
            }
        }
    }

    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare('
                INSERT INTO intern_applicants (full_name, email, phone, university, major, start_date, end_date, duration, position, cv_type, cv_value)
                VALUES (:full_name, :email, :phone, :university, :major, :start_date, :end_date, :duration, :position, :cv_type, :cv_value)
            ');
            $stmt->execute([
                ':full_name' => $fullName,
                ':email' => $email !== '' ? $email : null,
                ':phone' => $phone !== '' ? $phone : null,
                ':university' => $university !== '' ? $university : null,
                ':major' => $major !== '' ? $major : null,
                ':start_date' => $startDate !== '' ? $startDate : null,
                ':end_date' => $endDate,
                ':duration' => $duration,
                ':position' => $position,
                ':cv_type' => $cvType,
                ':cv_value' => $cvValue,
            ]);
            $messages[] = 'Pendaftaran magang berhasil disimpan!';
            
            // Reset form fields
            $fullName = $email = $phone = $university = $major = $startDate = $cvLink = '';
        } catch (Throwable $e) {
            $errors[] = 'Gagal menyimpan data: ' . $e->getMessage();
        }
    }
}

$username = $_SESSION['username'] ?? 'Pengguna';
?>
<?php require_once __DIR__ . '/includes/view-header.php'; ?>

<div class="flex justify-center">
    <div class="glass w-full max-w-3xl" style="padding: 2.5rem;">
        <div class="text-center mb-8">
            <h2 class="text-gradient" style="font-size: 2rem; margin: 0;">Form Pendaftaran Magang</h2>
            <p style="color: var(--text-muted); margin-top: 0.5rem;">Isi formulir lengkap untuk bergabung dengan Rumah BUMN.</p>
        </div>

        <?php if (!empty($messages)): ?>
            <?php foreach ($messages as $message): ?>
                <div style="background: rgba(34,197,94,0.1); color: #4ade80; border: 1px solid rgba(34,197,94,0.3); padding: 1rem; border-radius: 12px; margin-bottom: 1.5rem; text-align: center;">
                    ✅ <?= safe($message) ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
             <div class="flex-col flex gap-2 mb-6">
                <?php foreach ($errors as $error): ?>
                    <div style="background: rgba(248,113,113,0.1); color: #f87171; border: 1px solid rgba(248,113,113,0.3); padding: 0.75rem; border-radius: 12px;">
                        ⚠️ <?= safe($error) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post" action="intern-apply.php" enctype="multipart/form-data" class="flex-col flex gap-5">
            <div>
                <label>Nama Lengkap</label>
                <input type="text" name="full_name" required placeholder="Masukkan nama lengkap..." value="<?= safe($fullName ?? '') ?>">
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                 <div>
                    <label>Asal Kampus / Sekolah</label>
                    <input type="text" name="university" required placeholder="Nama Universitas/Sekolah" value="<?= safe($university ?? '') ?>">
                </div>
                <div>
                     <label>Jurusan / Prodi</label>
                    <input type="text" name="major" required placeholder="Jurusan Anda" value="<?= safe($major ?? '') ?>">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label>Email</label>
                    <input type="email" name="email" placeholder="email@contoh.com" value="<?= safe($email ?? '') ?>">
                </div>
                <div>
                    <label>Nomor WhatsApp</label>
                    <input type="text" name="phone" placeholder="08..." value="<?= safe($phone ?? '') ?>">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label>Posisi Magang</label>
                    <select name="position" required>
                        <option value="Team PR">Team PR</option>
                        <option value="Team Desain">Team Desain</option>
                        <option value="IT Support">IT Support</option>
                        <option value="Team BA">Team BA</option>
                    </select>
                </div>
                <div>
                    <label>Durasi Magang</label>
                    <select name="duration" required>
                        <option value="1">1 Bulan</option>
                        <option value="2">2 Bulan</option>
                        <option value="3" selected>3 Bulan</option>
                        <option value="4">4 Bulan</option>
                        <option value="5">5 Bulan</option>
                        <option value="6">6 Bulan</option>
                    </select>
                </div>
            </div>

            <div>
                <label>Tanggal Mulai</label>
                 <input type="date" name="start_date" required value="<?= safe($startDate ?? '') ?>">
                 <p style="font-size: 0.75rem; color: var(--text-muted); margin-top: 0.25rem;">*Tanggal selesai akan dihitung otomatis berdasarkan durasi.</p>
            </div>

            <div style="border-top: 1px solid var(--glass-border); padding-top: 1.5rem; margin-top: 0.5rem;">
                <label>Upload CV / Portfolio</label>
                <div class="flex gap-4 mb-3">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="radio" name="cv_type" value="link" checked onclick="toggleCv('link')">
                        <span>Link (Gdrive/Linkedin)</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                         <input type="radio" name="cv_type" value="upload" onclick="toggleCv('upload')">
                        <span>Upload File (PDF)</span>
                    </label>
                </div>

                <div id="cv-link-field">
                    <input type="url" name="cv_link" placeholder="https://..." value="<?= safe($cvLink ?? '') ?>">
                </div>
                <div id="cv-upload-field" style="display: none;">
                    <input type="file" name="cv_file" accept=".pdf,.doc,.docx" style="padding: 0.5rem; background: rgba(255,255,255,0.05);">
                </div>
            </div>

            <button type="submit" class="btn btn-primary w-full" style="justify-content: center; margin-top: 1rem; font-size: 1.1rem; padding: 1rem;">
                🚀 Kirim Pendaftaran
            </button>
        </form>
    </div>
</div>

<script>
function toggleCv(type) {
    const linkField = document.getElementById('cv-link-field');
    const uploadField = document.getElementById('cv-upload-field');
    const linkInput = linkField.querySelector('input');
    const uploadInput = uploadField.querySelector('input');

    if (type === 'link') {
        linkField.style.display = 'block';
        uploadField.style.display = 'none';
        linkInput.required = true;
        uploadInput.required = false;
    } else {
        linkField.style.display = 'none';
        uploadField.style.display = 'block';
        linkInput.required = false;
        uploadInput.required = true;
    }
}
</script>

<?php require_once __DIR__ . '/includes/view-footer.php'; ?>
