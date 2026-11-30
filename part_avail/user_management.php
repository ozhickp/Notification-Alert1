<?php
/**
 * user_management.php - Maintenance Hub
 *
 * ASUMSI (sesuaikan dengan project kamu):
 *  1. Koneksi database diambil dari config.php (menyediakan variabel $pdo, sama seperti login_user.php).
 *  2. Tabel `users` dengan kolom: id, username, nik, full_name, password, role, created_at
 *     (SQL contoh ada di paling bawah file ini).
 *  3. Session login menyimpan: $_SESSION['role'] dan $_SESSION['username'].
 *  4. Hanya role 'superadmin' yang boleh membuka halaman ini.
 */

if (session_status() === PHP_SESSION_NONE) session_start();

/* ---------- AKSES: hanya superadmin ---------- */
if (empty($_SESSION['username']) || ($_SESSION['role'] ?? '') !== 'superadmin') {
    header('Location: login_admin.php?redirect=user_management.php');
    exit;
}

/* ---------- KONEKSI (dari config.php, menyediakan $pdo) ---------- */
require_once __DIR__ . '/config.php';

/* ---------- KONSTANTA ---------- */
const ROLES = [
    'superadmin'        => 'Super Admin',
    'admin_maintenance' => 'Admin Maintenance',
    'admin_conrod'      => 'Admin Conrod',
    'technician'        => 'Technician',
];

/* ---------- CSRF ---------- */
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf'];

function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function flash($type, $msg) { $_SESSION['flash'] = ['type' => $type, 'msg' => $msg]; }

/* ---------- HANDLE POST ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, $_POST['csrf'] ?? '')) {
        flash('error', 'Sesi tidak valid. Silakan coba lagi.');
        header('Location: user_management.php');
        exit;
    }

    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'add') {
            $username  = trim($_POST['username'] ?? '');
            $nik       = trim($_POST['nik'] ?? '');
            $full_name = trim($_POST['full_name'] ?? '');
            $role      = $_POST['role'] ?? '';
            $password  = $_POST['password'] ?? '';

            if ($username === '' || $full_name === '' || !isset(ROLES[$role])) {
                throw new RuntimeException('Username, nama lengkap, dan role wajib diisi.');
            }
            if (strlen($password) < 6) {
                throw new RuntimeException('Password minimal 6 karakter.');
            }

            $chk = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ? OR (? <> "" AND nik = ?)');
            $chk->execute([$username, $nik, $nik]);
            if ($chk->fetchColumn() > 0) {
                throw new RuntimeException('Username atau NIK sudah terdaftar.');
            }

            $ins = $pdo->prepare('INSERT INTO users (username, nik, full_name, password, role) VALUES (?, ?, ?, ?, ?)');
            $ins->execute([$username, $nik !== '' ? $nik : null, $full_name, password_hash($password, PASSWORD_DEFAULT), $role]);
            flash('success', "User \"$username\" berhasil ditambahkan.");

        } elseif ($action === 'edit') {
            $id        = (int)($_POST['id'] ?? 0);
            $username  = trim($_POST['username'] ?? '');
            $nik       = trim($_POST['nik'] ?? '');
            $full_name = trim($_POST['full_name'] ?? '');
            $role      = $_POST['role'] ?? '';
            $password  = $_POST['password'] ?? '';

            if ($id <= 0 || $username === '' || $full_name === '' || !isset(ROLES[$role])) {
                throw new RuntimeException('Data tidak lengkap.');
            }

            $chk = $pdo->prepare('SELECT COUNT(*) FROM users WHERE (username = ? OR (? <> "" AND nik = ?)) AND id <> ?');
            $chk->execute([$username, $nik, $nik, $id]);
            if ($chk->fetchColumn() > 0) {
                throw new RuntimeException('Username atau NIK sudah dipakai user lain.');
            }

            // Cegah superadmin menurunkan role dirinya sendiri
            $me = $pdo->prepare('SELECT id FROM users WHERE username = ?');
            $me->execute([$_SESSION['username']]);
            $myId = (int)$me->fetchColumn();
            if ($id === $myId && $role !== 'superadmin') {
                throw new RuntimeException('Kamu tidak bisa menurunkan role akunmu sendiri.');
            }

            if ($password !== '') {
                if (strlen($password) < 6) throw new RuntimeException('Password minimal 6 karakter.');
                $upd = $pdo->prepare('UPDATE users SET username=?, nik=?, full_name=?, role=?, password=? WHERE id=?');
                $upd->execute([$username, $nik !== '' ? $nik : null, $full_name, $role, password_hash($password, PASSWORD_DEFAULT), $id]);
            } else {
                $upd = $pdo->prepare('UPDATE users SET username=?, nik=?, full_name=?, role=? WHERE id=?');
                $upd->execute([$username, $nik !== '' ? $nik : null, $full_name, $role, $id]);
            }
            flash('success', 'User berhasil diperbarui.');

        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);

            $me = $pdo->prepare('SELECT id FROM users WHERE username = ?');
            $me->execute([$_SESSION['username']]);
            if ($id === (int)$me->fetchColumn()) {
                throw new RuntimeException('Kamu tidak bisa menghapus akunmu sendiri.');
            }

            $del = $pdo->prepare('DELETE FROM users WHERE id = ?');
            $del->execute([$id]);
            flash('success', 'User berhasil dihapus.');
        }
    } catch (RuntimeException $ex) {
        flash('error', $ex->getMessage());
    } catch (PDOException $ex) {
        flash('error', 'Terjadi kesalahan database.');
    }

    header('Location: user_management.php');
    exit;
}

/* ---------- DATA ---------- */
$q          = trim($_GET['q'] ?? '');
$roleFilter = $_GET['role'] ?? '';

$sql    = 'SELECT id, username, nik, full_name, role, created_at FROM users WHERE 1=1';
$params = [];
if ($q !== '') {
    $sql .= ' AND (username LIKE ? OR full_name LIKE ? OR nik LIKE ?)';
    $like = "%$q%";
    array_push($params, $like, $like, $like);
}
if (isset(ROLES[$roleFilter])) {
    $sql .= ' AND role = ?';
    $params[] = $roleFilter;
}
$sql .= ' ORDER BY FIELD(role, "superadmin","admin_maintenance","admin_conrod","technician"), full_name';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$roleBadge = [
    'superadmin'        => 'bg-purple-100 text-purple-700',
    'admin_maintenance' => 'bg-blue-100 text-blue-700',
    'admin_conrod'      => 'bg-orange-100 text-orange-700',
    'technician'        => 'bg-slate-100 text-slate-600',
];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - Maintenance Hub</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: #f8fafc;
        }
    </style>
</head>

<body class="min-h-screen text-slate-800">

    <!-- Topbar -->
    <header class="bg-white border-b border-slate-200">
        <div class="max-w-6xl mx-auto px-6 py-4 flex items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <a href="index.php" class="w-9 h-9 rounded-xl bg-slate-100 hover:bg-slate-800 hover:text-white text-slate-600 flex items-center justify-center transition">
                    <i class="fas fa-arrow-left text-sm"></i>
                </a>
                <div>
                    <h1 class="text-lg font-extrabold tracking-tight">User Management</h1>
                    <p class="text-[11px] text-slate-400 font-medium">Maintenance Hub - PT. Yanmar Diesel Indonesia</p>
                </div>
            </div>
            <div class="text-xs text-slate-500 flex items-center gap-2">
                <i class="fas fa-user-shield"></i>
                <span class="font-semibold"><?= e($_SESSION['username']) ?></span>
            </div>
        </div>
    </header>

    <main class="max-w-6xl mx-auto px-6 py-8">

        <?php if ($flash): ?>
            <div class="mb-5 px-4 py-3 rounded-xl text-sm font-medium flex items-center gap-2
                <?= $flash['type'] === 'success' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-red-50 text-red-700 border border-red-200' ?>">
                <i class="fas <?= $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
                <?= e($flash['msg']) ?>
            </div>
        <?php endif; ?>

        <!-- Toolbar -->
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 mb-5">
            <form method="get" class="flex flex-col sm:flex-row gap-2 flex-1">
                <div class="relative flex-1 max-w-sm">
                    <i class="fas fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari username, nama, atau NIK"
                        class="w-full pl-9 pr-3 py-2 text-sm rounded-xl border border-slate-300 bg-white focus:outline-none focus:ring-2 focus:ring-slate-300">
                </div>
                <select name="role" onchange="this.form.submit()"
                    class="px-3 py-2 text-sm rounded-xl border border-slate-300 bg-white focus:outline-none">
                    <option value="">Semua role</option>
                    <?php foreach (ROLES as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= $roleFilter === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="px-4 py-2 text-sm font-semibold rounded-xl bg-slate-800 text-white hover:bg-slate-700 transition">Cari</button>
            </form>

            <button onclick="openAdd()"
                class="inline-flex items-center justify-center gap-2 px-4 py-2 text-sm font-bold rounded-xl text-white transition"
                style="background:#5f0f40;">
                <i class="fas fa-user-plus"></i> Tambah User
            </button>
        </div>

        <!-- Table -->
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-[11px] uppercase tracking-widest text-slate-400">
                        <tr>
                            <th class="text-left px-4 py-3 font-bold">Nama</th>
                            <th class="text-left px-4 py-3 font-bold">Username</th>
                            <th class="text-left px-4 py-3 font-bold">NIK</th>
                            <th class="text-left px-4 py-3 font-bold">Role</th>
                            <th class="text-left px-4 py-3 font-bold">Dibuat</th>
                            <th class="text-right px-4 py-3 font-bold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (!$users): ?>
                            <tr>
                                <td colspan="6" class="px-4 py-10 text-center text-slate-400 text-sm">Tidak ada user ditemukan.</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($users as $u): ?>
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-3 font-semibold"><?= e($u['full_name']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= e($u['username']) ?></td>
                                <td class="px-4 py-3 text-slate-500"><?= e($u['nik'] ?: '-') ?></td>
                                <td class="px-4 py-3">
                                    <span class="px-2.5 py-1 rounded-full text-[11px] font-bold <?= $roleBadge[$u['role']] ?? 'bg-slate-100 text-slate-600' ?>">
                                        <?= e(ROLES[$u['role']] ?? $u['role']) ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-slate-400 text-xs"><?= e($u['created_at'] ? date('d M Y', strtotime($u['created_at'])) : '-') ?></td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <button onclick='openEdit(<?= json_encode([
                                                                    "id" => (int)$u["id"], "username" => $u["username"], "nik" => $u["nik"],
                                                                    "full_name" => $u["full_name"], "role" => $u["role"]
                                                                ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'
                                        class="w-8 h-8 rounded-lg text-slate-500 hover:bg-slate-800 hover:text-white transition" title="Edit">
                                        <i class="fas fa-pen text-xs"></i>
                                    </button>
                                    <?php if ($u['username'] !== $_SESSION['username']): ?>
                                        <button onclick='openDelete(<?= (int)$u["id"] ?>, <?= json_encode($u["username"], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'
                                            class="w-8 h-8 rounded-lg text-red-500 hover:bg-red-600 hover:text-white transition" title="Hapus">
                                            <i class="fas fa-trash text-xs"></i>
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="px-4 py-3 border-t border-slate-100 text-xs text-slate-400">
                Total: <?= count($users) ?> user
            </div>
        </div>
    </main>

    <!-- Modal Add/Edit -->
    <div id="modalForm" class="hidden fixed inset-0 z-50 bg-slate-900/50 items-center justify-center p-4">
        <div class="bg-white rounded-2xl w-full max-w-md max-h-[90vh] flex flex-col">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <h2 id="formTitle" class="font-bold text-base">Tambah User</h2>
                <button onclick="closeModals()" class="text-slate-400 hover:text-slate-700"><i class="fas fa-xmark"></i></button>
            </div>
            <form method="post" class="flex flex-col min-h-0">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" id="fAction" value="add">
                <input type="hidden" name="id" id="fId" value="">

                <div class="px-6 py-4 space-y-3 overflow-y-auto">
                    <div>
                        <label class="text-xs font-semibold text-slate-600">Nama Lengkap</label>
                        <input type="text" name="full_name" id="fName" required
                            class="mt-1 w-full px-3 py-2 text-sm rounded-xl border border-slate-300 focus:outline-none focus:ring-2 focus:ring-slate-300">
                    </div>
                    <div>
                        <label class="text-xs font-semibold text-slate-600">Username</label>
                        <input type="text" name="username" id="fUser" required autocomplete="off"
                            class="mt-1 w-full px-3 py-2 text-sm rounded-xl border border-slate-300 focus:outline-none focus:ring-2 focus:ring-slate-300">
                    </div>
                    <div>
                        <label class="text-xs font-semibold text-slate-600">NIK <span class="text-slate-400 font-normal">(opsional, untuk login foreman)</span></label>
                        <input type="text" name="nik" id="fNik" autocomplete="off"
                            class="mt-1 w-full px-3 py-2 text-sm rounded-xl border border-slate-300 focus:outline-none focus:ring-2 focus:ring-slate-300">
                    </div>
                    <div>
                        <label class="text-xs font-semibold text-slate-600">Role</label>
                        <select name="role" id="fRole" required
                            class="mt-1 w-full px-3 py-2 text-sm rounded-xl border border-slate-300 bg-white focus:outline-none focus:ring-2 focus:ring-slate-300">
                            <?php foreach (ROLES as $k => $label): ?>
                                <option value="<?= e($k) ?>"><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="text-xs font-semibold text-slate-600">Password <span id="pwHint" class="text-slate-400 font-normal"></span></label>
                        <input type="password" name="password" id="fPass" autocomplete="new-password"
                            class="mt-1 w-full px-3 py-2 text-sm rounded-xl border border-slate-300 focus:outline-none focus:ring-2 focus:ring-slate-300">
                    </div>
                </div>

                <div class="px-6 py-4 border-t border-slate-100 flex justify-end gap-2">
                    <button type="button" onclick="closeModals()" class="px-4 py-2 text-sm font-semibold rounded-xl border border-slate-300 text-slate-600 hover:bg-slate-50">Batal</button>
                    <button type="submit" class="px-4 py-2 text-sm font-bold rounded-xl text-white" style="background:#5f0f40;">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Delete -->
    <div id="modalDelete" class="hidden fixed inset-0 z-50 bg-slate-900/50 items-center justify-center p-4">
        <div class="bg-white rounded-2xl w-full max-w-sm p-6">
            <div class="w-12 h-12 rounded-2xl bg-red-50 text-red-600 flex items-center justify-center mb-4">
                <i class="fas fa-triangle-exclamation text-lg"></i>
            </div>
            <h2 class="font-bold text-base mb-1">Hapus user?</h2>
            <p class="text-sm text-slate-500 mb-5">User <b id="delName"></b> akan dihapus permanen dan tidak bisa dikembalikan.</p>
            <form method="post" class="flex justify-end gap-2">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" id="delId">
                <button type="button" onclick="closeModals()" class="px-4 py-2 text-sm font-semibold rounded-xl border border-slate-300 text-slate-600 hover:bg-slate-50">Batal</button>
                <button type="submit" class="px-4 py-2 text-sm font-bold rounded-xl bg-red-600 text-white hover:bg-red-700">Hapus</button>
            </form>
        </div>
    </div>

    <script>
        const $ = id => document.getElementById(id);

        function show(id) { $(id).classList.remove('hidden'); $(id).classList.add('flex'); }
        function closeModals() {
            ['modalForm', 'modalDelete'].forEach(id => { $(id).classList.add('hidden'); $(id).classList.remove('flex'); });
        }

        function openAdd() {
            $('formTitle').textContent = 'Tambah User';
            $('fAction').value = 'add';
            $('fId').value = '';
            $('fName').value = '';
            $('fUser').value = '';
            $('fNik').value = '';
            $('fRole').value = 'technician';
            $('fPass').value = '';
            $('fPass').required = true;
            $('pwHint').textContent = '(min. 6 karakter)';
            show('modalForm');
        }

        function openEdit(u) {
            $('formTitle').textContent = 'Edit User';
            $('fAction').value = 'edit';
            $('fId').value = u.id;
            $('fName').value = u.full_name;
            $('fUser').value = u.username;
            $('fNik').value = u.nik || '';
            $('fRole').value = u.role;
            $('fPass').value = '';
            $('fPass').required = false;
            $('pwHint').textContent = '(kosongkan jika tidak diganti)';
            show('modalForm');
        }

        function openDelete(id, name) {
            $('delId').value = id;
            $('delName').textContent = name;
            show('modalDelete');
        }

        document.addEventListener('keydown', e => { if (e.key === 'Escape') closeModals(); });
        ['modalForm', 'modalDelete'].forEach(id => {
            $(id).addEventListener('click', e => { if (e.target === $(id)) closeModals(); });
        });
    </script>

</body>

</html>
<?php
/*
-- SQL contoh tabel users (jalankan hanya kalau tabelnya belum ada)
CREATE TABLE IF NOT EXISTS users (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username   VARCHAR(50)  NOT NULL UNIQUE,
    nik        VARCHAR(30)  NULL UNIQUE,
    full_name  VARCHAR(100) NOT NULL,
    password   VARCHAR(255) NOT NULL,
    role       ENUM('superadmin','admin_maintenance','admin_conrod','technician') NOT NULL DEFAULT 'technician',
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
*/