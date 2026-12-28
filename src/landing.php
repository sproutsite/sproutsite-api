<!doctype html>
<html lang="en-US">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Test contact forms for static Sproutsite websites with a protected endpoint for JSON and HTML submissions.">
    <title>Sproutsite API</title>
    <link rel="icon" href="/assets/sproutsite-logo.svg" type="image/svg+xml">
    <link rel="stylesheet" href="/assets/sproutsite-api.css">
</head>
<body>
    <main>
        <header class="hero">
            <div class="wrap">
                <a class="brand" href="https://sproutsite.dev/">
                    <img src="/assets/sproutsite-logo-horizontal.svg" width="171" height="40" alt="Sproutsite home">
                </a>
                <h1>Sproutsite API</h1>
                <p>Test how your contact form submits data from a static Sproutsite website.</p>
            </div>
        </header>
        <section class="wrap setup" aria-labelledby="contact">
            <h2 id="contact">Test a contact form</h2>
            <p>Send a sample submission as JSON or from a native HTML form. A valid request returns a test confirmation. The service discards the submission after validation.</p>
            <label for="endpoint">Contact test endpoint <span class="method">POST</span></label>
            <input id="endpoint" type="text" value="https://api.sproutsite.dev/contact" readonly spellcheck="false" autocapitalize="off">
            <p class="access">A test key is required. Use sample data for your tests.</p>
            <nav aria-label="Sproutsite resources">
                <a href="https://github.com/sproutsite/sproutsite-api#endpoints-and-request-formats">Request formats and examples</a>
                <a href="https://github.com/sproutsite/sproutsite-api#test-storage-and-image-uploads">Test storage and image uploads</a>
                <a href="https://sproutsite.dev/documentation/">Sproutsite documentation</a>
            </nav>
        </section>
    </main>
    <footer class="wrap release">
        <p>Version <?= htmlspecialchars(SPROUTSITE_API_VERSION, ENT_QUOTES, 'UTF-8') ?></p>
    </footer>
</body>
</html>
