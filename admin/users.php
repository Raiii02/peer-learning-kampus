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

// tutor = punya minimal satu mata kuliah yang disetujui
$isTutorSql = "EXISTS (SELECT 1 FROM Tutor_Mata_Kuliah t WHERE t.id_user = u.id_user AND t.status_verifikasi = 'Disetujui')";

$users = $conn->query("
    SELECT u.id_user, u.nim_nip, u.nama, u.email, u.role, u.prodi, u.angkatan,
           u.status_akun, u.created_at, $isTutorSql AS is_tutor
    FROM Users u
    ORDER BY u.created_at ASC, u.id_user ASC
")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Kelola User - PEERS';
require_once __DIR__ . '/../components/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/admin-sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Kelola User</h2>

        <div class="card admin-filter-bar" id="users-filter-bar">
            <div class="admin-filter-pills">
                <?php foreach (['' => 'Semua', 'Mahasiswa' => 'Mahasiswa', 'Tutor' => 'Tutor', 'Admin' => 'Admin'] as $val => $label): ?>
                    <button type="button" class="btn btn-sm <?= $val === '' ? 'btn-primary' : 'btn-outline' ?>" data-role-filter="<?= htmlspecialchars($val) ?>"><?= htmlspecialchars($label) ?></button>
                <?php endforeach; ?>
            </div>
            <div style="display:flex; align-items:center; gap:0.75rem; flex-wrap:wrap;">
                <input type="search" id="users-search" class="form-control" placeholder="Cari nama, email, NIM..." style="width:220px; padding:0.42rem 0.85rem !important; font-size:0.85rem;">
                <small id="users-count" class="text-muted"></small>
            </div>
        </div>

        <div class="table-responsive card" style="padding: 0; overflow-x: auto;">
            <?php if ($users): ?>
                <table id="tbl-admin-users" class="table" data-no-filter style="margin: 0;">
                    <thead>
                        <tr>
                            <th>NO</th>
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
                            <tr data-role="<?= htmlspecialchars($u['role']) ?>" data-tutor="<?= $u['is_tutor'] ? '1' : '0' ?>">
                                <td data-no></td>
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
            <?php else: ?>
                <div style="text-align: center; padding: 3rem 1.5rem;">
                    <div style="font-size: 2.75rem; line-height: 1; margin-bottom: 0.75rem;">👥</div>
                    <h3 style="margin: 0 0 0.4rem;">Belum Ada User</h3>
                    <p class="text-muted" style="margin: 0;">Belum ada akun terdaftar di sistem.</p>
                </div>
            <?php endif; ?>
        </div>

        <div id="users-pager" class="admin-filter-pills" style="justify-content:center; margin-top:1.1rem;"></div>
    </div>
</div>

<script>
    (() => {
        const table = document.getElementById("tbl-admin-users");
        if (!table) return;
        const tbody = table.querySelector("tbody");
        const rows = Array.from(tbody.querySelectorAll("tr"));
        const pills = Array.from(document.querySelectorAll("#users-filter-bar [data-role-filter]"));
        const searchInput = document.getElementById("users-search");
        const counter = document.getElementById("users-count");
        const pager = document.getElementById("users-pager");
        const perPage = 10;

        const emptyRow = document.createElement("tr");
        emptyRow.style.display = "none";
        emptyRow.innerHTML = `<td colspan="7" style="padding:2.5rem 1rem;text-align:center;">
        <div style="font-size:1.75rem;margin-bottom:0.35rem;">🔍</div>
        <strong style="color:#0f172a;">User tidak ditemukan</strong>
        <div class="rt-empty-msg text-muted" style="font-size:0.85rem;margin-top:0.2rem;"></div>
    </td>`;
        tbody.appendChild(emptyRow);

        let activeRole = new URLSearchParams(window.location.search).get("role") || "";
        let page = 1;

        function render() {
            const raw = searchInput.value.trim();
            const q = raw.toLowerCase();

            const matched = rows.filter((r) => {
                const matchRole = !activeRole ||
                    (activeRole === "Tutor" ? r.dataset.tutor === "1" : r.dataset.role === activeRole);
                const matchQuery = !q || r.textContent.toLowerCase().includes(q);
                return matchRole && matchQuery;
            });

            const totalPages = Math.max(1, Math.ceil(matched.length / perPage));
            if (page > totalPages) page = totalPages;

            const start = (page - 1) * perPage;
            const end = start + perPage;

            rows.forEach((r) => (r.style.display = "none"));
            matched.slice(start, end).forEach((r, idx) => {
                r.style.display = "";
                const noCell = r.querySelector("[data-no]");
                if (noCell) noCell.textContent = String(start + idx + 1);
            });

            emptyRow.style.display = matched.length === 0 ? "" : "none";
            if (matched.length === 0) {
                emptyRow.querySelector(".rt-empty-msg").textContent = raw ?
                    `Tidak ada user yang cocok dengan "${raw}".` :
                    `Belum ada user pada kategori "${activeRole}".`;
            }

            const shown = matched.slice(start, end).length;
            counter.textContent = matched.length ?
                `Menampilkan ${shown} dari ${matched.length} data` :
                "Menampilkan 0 dari 0 data";

            pills.forEach((p) => {
                const isAct = p.dataset.roleFilter === activeRole;
                p.classList.toggle("btn-primary", isAct);
                p.classList.toggle("btn-outline", !isAct);
            });

            pager.innerHTML = "";
            if (totalPages > 1) {
                for (let i = 1; i <= totalPages; i++) {
                    const btn = document.createElement("button");
                    btn.type = "button";
                    btn.textContent = String(i);
                    btn.className = "btn btn-sm " + (i === page ? "btn-primary" : "btn-outline");
                    btn.addEventListener("click", () => {
                        page = i;
                        render();
                    });
                    pager.appendChild(btn);
                }
            }
        }

        pills.forEach((p) => {
            p.addEventListener("click", () => {
                activeRole = p.dataset.roleFilter || "";
                page = 1;
                const url = new URL(window.location.href);
                if (activeRole) url.searchParams.set("role", activeRole);
                else url.searchParams.delete("role");
                history.replaceState({}, "", url.toString());
                render();
            });
        });

        searchInput.addEventListener("input", () => {
            page = 1;
            render();
        });

        render();
    })();
</script>

<?php require_once __DIR__ . '/../components/footer.php'; ?>