<?php
/**
 * password_hash.php
 *
 * Tool sekali pakai untuk membuat hash bcrypt dari password baru.
 * Hasil hash-nya dipakai untuk UPDATE manual ke kolom `password` di tabel users.
 *
 * PENTING: hapus file ini dari server setelah selesai dipakai.
 * Siapa pun yang membuka file ini bisa membuat hash password.
 */

$hash = null;
$plain = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $plain = $_POST['password'] ?? '';
    if ($plain !== '') {
        $hash = password_hash($plain, PASSWORD_DEFAULT);
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Password Hash Generator</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: sans-serif; background:#f8fafc; }
    </style>
</head>

<body class="min-h-screen flex items-center justify-center p-6">

    <div class="w-full max-w-lg">

        <div class="bg-amber-50 border border-amber-200 text-amber-800 text-sm rounded-xl px-4 py-3 mb-4">
            <b>Perhatian:</b> ini tool sementara. Hapus file <code>password_hash.php</code> dari server setelah selesai digunakan.
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-6">
            <h1 class="text-lg font-bold text-slate-800 mb-1">Password Hash Generator</h1>
            <p class="text-sm text-slate-500 mb-5">Masukkan password baru, nanti akan dibuatkan hash bcrypt-nya.</p>

            <form method="post" class="space-y-3">
                <div>
                    <label class="text-xs font-semibold text-slate-600">Password Baru</label>
                    <input type="text" name="password" required value="<?= htmlspecialchars($plain) ?>"
                        placeholder="Ketik password baru di sini"
                        class="mt-1 w-full px-3 py-2 text-sm rounded-xl border border-slate-300 focus:outline-none focus:ring-2 focus:ring-slate-300">
                </div>
                <button type="submit" class="w-full px-4 py-2 text-sm font-bold rounded-xl text-white bg-slate-800 hover:bg-slate-700 transition">
                    Generate Hash
                </button>
            </form>

            <?php if ($hash): ?>
                <div class="mt-5 pt-5 border-t border-slate-100">
                    <label class="text-xs font-semibold text-slate-600">Hash Bcrypt</label>
                    <textarea readonly onclick="this.select()"
                        class="mt-1 w-full px-3 py-2 text-xs font-mono rounded-xl border border-slate-300 bg-slate-50 resize-none" rows="3"><?= htmlspecialchars($hash) ?></textarea>

                    <label class="text-xs font-semibold text-slate-600 mt-4 block">Query SQL (ganti username sesuai akun superadmin)</label>
                    <textarea readonly onclick="this.select()"
                        class="mt-1 w-full px-3 py-2 text-xs font-mono rounded-xl border border-slate-300 bg-slate-50 resize-none" rows="3">UPDATE users SET password = '<?= htmlspecialchars($hash) ?>' WHERE username = 'GANTI_USERNAME' AND role = 'superadmin';</textarea>
                </div>
            <?php endif; ?>
        </div>

    </div>

</body>

</html>