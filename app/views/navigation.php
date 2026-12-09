<?php
require_once __DIR__ . '/../middleware/auth.php';

require_login();

$currentPage = $_SERVER['SCRIPT_NAME'] ?? '';
$currentRole = $_SESSION['user_role'] ?? '';

$navigation = [
    ['Dashboard', '/dashboard.php', ['admin','receptionist','doctor','accountant']],
    ['Patients', '/patients/index.php', ['admin','receptionist']],
    ['Doctors', '/doctors/index.php', ['admin']],
    ['Appointments', '/appointments/index.php', ['admin','receptionist']],
    ['Departments', '/departments/index.php', ['admin']],
    ['Medical Records', '/medical-records/index.php', ['admin','doctor']],
    ['Prescriptions', '/prescriptions/index.php', ['admin','doctor']],
    ['Billing & Payments', '/billing/index.php', ['admin','accountant']],
    ['Reports & Analytics', '/reports/index.php', ['admin','accountant']],
    ['User Management', '/users/index.php', ['admin']],
    ['Audit Logs', '/audit-logs/index.php', ['admin']]
];
?>

<style>
.hms-global-nav {
    background: #102b46;
    color: white;
    padding: 16px 25px;
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 20px;
}

.hms-global-brand {
    color: white !important;
    font-size: 24px;
    font-weight: 800;
    text-decoration: none;
    margin-right: 15px;
}

.hms-global-links {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    flex: 1;
}

.hms-global-links a {
    color: #d7e5ef;
    padding: 10px 14px;
    border-radius: 7px;
    text-decoration: none;
    font-size: 14px;
}

.hms-global-links a:hover,
.hms-global-links a.current {
    background: #176b87;
    color: white;
}

.hms-global-logout {
    background: #ffffff;
    color: #102b46;
    border: none;
    padding: 10px 16px;
    border-radius: 7px;
    cursor: pointer;
}

.hms-breadcrumb {
    padding: 14px 25px;
    background: #ffffff;
    border-bottom: 1px solid #e2e8f0;
    font-size: 14px;
}

.hms-breadcrumb a {
    color: #176b87;
    text-decoration: none;
}

@media(max-width:700px) {
    .hms-global-nav {
        padding: 15px;
        gap: 12px;
    }

    .hms-global-links {
        width: 100%;
        flex-basis: 100%;
    }
}
</style>

<nav class="hms-global-nav">

    <a class="hms-global-brand"
       href="/dashboard.php"
       title="Return to dashboard">
        &#10010; HMS
    </a>

    <div class="hms-global-links">

        <?php foreach ($navigation as $item): ?>

            <?php if (in_array($currentRole, $item[2], true)): ?>

                <?php
                $active = $item[1] === '/dashboard.php'
                    ? $currentPage === $item[1]
                    : str_starts_with(
                        $currentPage,
                        dirname($item[1]).'/'
                    );
                ?>

                <a href="<?= e($item[1]) ?>"
                   class="<?= $active ? 'current' : '' ?>">
                    <?= e($item[0]) ?>
                </a>

            <?php endif; ?>

        <?php endforeach; ?>

    </div>

    <form method="POST" action="/auth/logout.php"
          style="margin:0">

        <input type="hidden" name="csrf_token"
               value="<?= e(csrf_token()) ?>">

        <button type="submit" class="hms-global-logout">
            Logout
        </button>

    </form>

</nav>

<div class="hms-breadcrumb">

    <a href="/dashboard.php">&#8962; Home</a>

    <?php foreach ($navigation as $item): ?>

        <?php if (
            $item[1] !== '/dashboard.php' &&
            str_starts_with(
                $currentPage,
                dirname($item[1]).'/'
            )
        ): ?>

            &rsaquo;

            <a href="<?= e($item[1]) ?>">
                <?= e($item[0]) ?>
            </a>

        <?php endif; ?>

    <?php endforeach; ?>

</div>
