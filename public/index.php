<?php
declare(strict_types=1);

$services = require dirname(__DIR__) . '/app/bootstrap.php';
$config = $services['config'];
$appName = htmlspecialchars(
    (string) ($config['app']['name'] ?? 'Online Store'),
    ENT_QUOTES,
    'UTF-8'
);
$baseUrl = rtrim((string) ($config['app']['base_url'] ?? ''), '/');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#171717">
    <title><?= $appName ?> — Coming together</title>
    <meta name="description" content="A considered shopping experience for beauty, fashion and everyday finds.">
    <link rel="stylesheet" href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/assets/css/app.css">
</head>
<body>
    <header class="site-header">
        <a class="brand" href="./" aria-label="<?= $appName ?> home"><?= $appName ?></a>
        <nav class="main-nav" id="main-nav" aria-label="Main navigation">
            <a href="#beauty">Beauty</a>
            <a href="#fashion">Fashion</a>
            <a href="#story">Our story</a>
            <a href="login.php">Account</a>
        </nav>
        <a class="header-action" href="#departments">Explore the store</a>
        <button class="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="main-nav" aria-expanded="false">
            <span></span><span></span><span></span>
        </button>
    </header>

    <main>
        <section class="hero" id="story">
            <p class="eyebrow">A new way to shop what you love</p>
            <h1>Good finds.<br><span>Great feeling.</span></h1>
            <p class="hero-copy">A thoughtfully curated destination for beauty, personal style and the little things that make every day better.</p>
            <a class="primary-action" href="#departments">Explore our departments <span aria-hidden="true">↗</span></a>
            <div class="hero-note"><span class="status-dot"></span> Our online store is taking shape</div>
        </section>

        <section class="departments" id="departments">
            <div class="section-heading">
                <div><p class="eyebrow">Find your something</p><h2>Explore the departments</h2></div>
                <p>Two worlds to start. Room for everything you love.</p>
            </div>
            <div class="department-grid">
                <a class="department-card beauty" id="beauty" href="category.php?slug=beauty-cosmetics">
                    <span class="department-number">01 / BEAUTY</span>
                    <span class="department-content"><span>Feel good<br>in your skin.</span><span class="department-link">Discover beauty ↗</span></span>
                </a>
                <a class="department-card fashion" id="fashion" href="category.php?slug=fashion-clothing">
                    <span class="department-number">02 / FASHION</span>
                    <span class="department-content"><span>Make every<br>look yours.</span><span class="department-link">Discover fashion ↗</span></span>
                </a>
            </div>
        </section>
    </main>

    <footer><span><?= $appName ?></span><span>Beauty · Fashion · More to come</span></footer>
    <script>
        (() => {
            const toggle = document.querySelector('.menu-toggle');
            const nav = document.querySelector('.main-nav');
            if (!toggle || !nav) return;

            const closeMenu = () => {
                nav.classList.remove('is-open');
                toggle.setAttribute('aria-expanded', 'false');
                toggle.setAttribute('aria-label', 'Open navigation menu');
            };

            toggle.addEventListener('click', () => {
                const isOpen = toggle.getAttribute('aria-expanded') === 'true';
                nav.classList.toggle('is-open', !isOpen);
                toggle.setAttribute('aria-expanded', String(!isOpen));
                toggle.setAttribute('aria-label', isOpen ? 'Open navigation menu' : 'Close navigation menu');
            });

            nav.querySelectorAll('a').forEach(link => link.addEventListener('click', closeMenu));
            document.addEventListener('keydown', event => {
                if (event.key === 'Escape') closeMenu();
            });
            document.addEventListener('click', event => {
                if (!nav.contains(event.target) && !toggle.contains(event.target)) closeMenu();
            });
        })();
    </script>
</body>
</html>
