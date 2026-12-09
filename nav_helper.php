<?php
// nav_helper.php
require_once "auth_guard.php";

if (!function_exists("digi_role")) {
    function digi_role(): string
    {
        if (function_exists("current_user_role")) {
            return strtolower(trim((string)current_user_role()));
        }
        return strtolower(trim((string)($_SESSION["role"] ?? $_SESSION["roli"] ?? "user")));
    }
}

if (!function_exists("digi_render_sidebar")) {
    function digi_render_sidebar(string $active = "dashboard", string $prefix = "ud"): void
    {
        $role = digi_role();
        $isAdmin = ($role === "admin");
        $dashUrl = $isAdmin ? "admin_dashboard.php?page=dashboard" : "user_dashboard.php";
        $p = preg_replace('/[^a-zA-Z0-9_-]/', '', $prefix) ?: "ud";
        ?>
        <aside class="<?= htmlspecialchars($p) ?>-sidebar">
            <div>
                <div class="<?= htmlspecialchars($p) ?>-brand">
                    <svg width="56" height="40" viewBox="0 0 120 86" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M32 74H88C100.15 74 110 64.15 110 52C110 40.55 101.26 31.14 90.08 30.1C86.48 14.92 72.84 3.6 56.5 3.6C37.54 3.6 22.18 18.96 22.18 37.92C22.18 38.96 22.22 39.99 22.31 41C12.18 42.36 4.4 51.02 4.4 61.5C4.4 68.4 12.24 74 32 74Z"
                              fill="#38bdf8" fill-opacity="0.38" stroke="#7dd3fc" stroke-width="5"/>
                        <path d="M58 60V31M58 31L45 44M58 31L71 44" stroke="#ffffff" stroke-width="6.2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <div class="<?= htmlspecialchars($p) ?>-brand-title">DigiArchive</div>
                    <div class="<?= htmlspecialchars($p) ?>-role-chip">
                        <?= $isAdmin ? "Administrator" : "Përdorues" ?>
                    </div>
                </div>

                <nav class="<?= htmlspecialchars($p) ?>-nav">
                    <a href="<?= htmlspecialchars($dashUrl) ?>" class="<?= $active === "dashboard" ? "active" : "" ?>">
                        🏠 Dashboard
                    </a>
                    <a href="documents.php" class="<?= $active === "documents" ? "active" : "" ?>">
                        <span>📄 Dokumentet</span><span>⌄</span>
                    </a>
                    <a href="upload_document.php" class="<?= $active === "upload" ? "active" : "" ?>">
                        ⬆️ Ngarko Dokument
                    </a>
                    <a href="archive.php" class="<?= $active === "archive" ? "active" : "" ?>">
                        🗂️ Arkiva Digjitale
                    </a>
                    <?php if ($isAdmin): ?>
                        <a href="admin_dashboard.php?page=categories" class="<?= $active === "categories" ? "active" : "" ?>">
                            <span>📁 Kategoritë</span><span>›</span>
                        </a>
                        <a href="users.php" class="<?= $active === "users" ? "active" : "" ?>">
                            👥 Përdoruesit
                        </a>
                        <a href="history.php" class="<?= $active === "history" ? "active" : "" ?>">
                            🕒 Historiku
                        </a>
                    <?php endif; ?>
                    <a href="settings.php" class="<?= $active === "settings" ? "active" : "" ?>">
                        ⚙️ Cilësimet
                    </a>
                    <?php if ($isAdmin): ?>
                        <a href="admin_dashboard.php?page=reports" class="<?= $active === "reports" ? "active" : "" ?>">
                            📊 Raportet
                        </a>
                    <?php else: ?>
                        <a href="katalogu.php" class="<?= $active === "catalog" ? "active" : "" ?>">
                            📚 Arkivi Publik
                        </a>
                        <a href="about.php" class="<?= $active === "about" ? "active" : "" ?>">
                            ℹ️ Rreth Nesh
                        </a>
                        <a href="contact.php" class="<?= $active === "contact" ? "active" : "" ?>">
                            ✉️ Kontakti
                        </a>
                    <?php endif; ?>
                </nav>
            </div>

            <a href="logout.php" class="<?= htmlspecialchars($p) ?>-logout">↪ Dil nga llogaria</a>
        </aside>
        <?php
    }
}