<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';

check_session_timeout();

if (
    !isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'admin'
) {
    header('Location: ../index.php');
    exit;
}

$role   = $_GET['role'] ?? '';
$status = $_GET['status'] ?? '';
$q      = trim($_GET['q'] ?? '');
$page   = max(1, (int) ($_GET['page'] ?? 1));
$limit  = 10;

// tutor = punya minimal satu mata kuliah yang disetujui
$isTutorSql = "EXISTS (SELECT 1 FROM Tutor_Mata_Kuliah t WHERE t.id_user = u.id_user AND t.status_verifikasi = 'Disetujui')";

$where  = ['1=1'];
$params = [];

if ($role === 'Admin') {
    $where[] = "u.role = 'Admin'";
} elseif ($role === 'Mahasiswa') {
    $where[] = "u.role = 'Mahasiswa'";
} elseif ($role === 'Tutor') {
    $where[] = $isTutorSql;
}
if ($status === 'Aktif' || $status === 'Nonaktif') {
    $where[]  = 'u.status_akun = ?';
    $params[] = $status;
}
if ($q !== '') {
    $where[] = '(u.nama LIKE ? OR u.email LIKE ? OR u.nim_nip LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
}
$whereSql = implode(' AND ', $where);

$stmt = $conn->prepare("SELECT COUNT(*) FROM Users u WHERE $whereSql");
$stmt->execute($params);
$total = (int) $stmt->get_result()->fetch_row()[0];
$totalPages = max(1, (int) ceil($total / $limit));
$page = min($page, $totalPages);
$offset = ($page - 1) * $limit;

$stmt = $conn->prepare("
    SELECT u.id_user, u.nim_nip, u.nama, u.email, u.role, u.prodi, u.angkatan,
           u.status_akun, u.created_at, $isTutorSql AS is_tutor
    FROM Users u
    WHERE $whereSql
    ORDER BY u.created_at DESC, u.id_user DESC
    LIMIT $limit OFFSET $offset
");
$stmt->execute($params);
$users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Kelola User - PEERS';
require_once __DIR__ . '/../components/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/admin-sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Kelola User</h2>

        <div class="card" style="margin: 1.25rem 0 1.5rem; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
            <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
                <?php foreach (['' => 'Semua', 'Mahasiswa' => 'Mahasiswa', 'Tutor' => 'Tutor', 'Admin' => 'Admin'] as $val => $label): ?>
                    <a href="?role=<?= $val ?>" class="btn btn-sm <?= $role === $val ? 'btn-primary' : 'btn-outline' ?>"><?= $label ?></a>
                <?php endforeach; ?>
            </div>
            <form method="GET" style="display: flex; gap: 0.5rem;">
                <input type="hidden" name="role" value="<?= htmlspecialchars($role) ?>">
                <input type="text" name="q" class="form-control" placeholder="Cari nama, email, NIM" value="<?= htmlspecialchars($q) ?>">
                <button type="submit" class="btn btn-outline btn-sm">Cari</button>
            </form>
        </div>

        <?php if ($users): ?>
            <div class="table-responsive card" style="padding: 0; overflow-x: auto;">
                <table class="table" style="margin: 0;">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>NIM</th>
                            <th>Nama &amp; Email</th>
                            <th>Role</th>
                            <th>Prodi</th>
                            <th>Status</th>
                            <th>Daftar</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $u): ?>
                            <tr>
                                <td><?= (int) $u['id_user'] ?></td>
                                <td><?= htmlspecialchars($u['nim_nip']) ?></td>
                                <td><strong><?= htmlspecialchars($u['nama']) ?></strong><br><span class="text-muted"><?= htmlspecialchars($u['email']) ?></span></td>
                                <td>
                                    <span class="badge <?= $u['role'] === 'Admin' ? 'badge-danger' : 'badge-info' ?>"><?= htmlspecialchars($u['role']) ?></span>
                                    <?php if ($u['is_tutor']): ?><span class="badge badge-primary">Tutor</span><?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($u['prodi'] ?? '-') ?><br><span class="text-muted"><?= htmlspecialchars($u['angkatan'] ?? '') ?></span></td>
                                <td><span class="badge <?= $u['status_akun'] === 'Aktif' ? 'badge-success' : 'badge-danger' ?>"><?= htmlspecialchars($u['status_akun']) ?></span></td>
                                <td><?= date('d M Y', strtotime($u['created_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <div style="display: flex; gap: 0.5rem; justify-content: center; margin-top: 1rem;">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <a class="btn btn-sm <?= $i === $page ? 'btn-primary' : 'btn-outline' ?>"
                            href="?<?= htmlspecialchars(http_build_query(['role' => $role, 'status' => $status, 'q' => $q, 'page' => $i])) ?>"><?= $i ?></a>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="card" style="text-align: center; padding: 3rem 1.5rem;">
                <div style="font-size: 2.75rem; line-height: 1; margin-bottom: 0.75rem;">👥</div>
                <h3 style="margin: 0 0 0.4rem;">User Tidak Ditemukan</h3>
                <p class="text-muted" style="max-width: 400px; margin: 0 auto 1.25rem;">
                    Tidak ada akun yang sesuai dengan filter atau kata kunci pencarian.
                </p>
                <a href="users.php" class="btn btn-outline btn-sm">Reset Filter</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../components/footer.php'; ?>