<?php
/**
 * index.php — THE FAKE FORTUNE TELLER.
 *
 * One page, two jobs:
 *   1. Show the form (HTML frontend) and read what the user typed (PHP backend).
 *   2. Ask fortune.php for a ridiculous reading and print it.
 *
 * PHP concepts demonstrated on this page:
 *   - $_POST and $_SESSION superglobals
 *   - Form validation with isset() / empty() / ctype_digit()
 *   - if / elseif / else and foreach
 *   - Type casting and type hints
 *   - A counter stored in the session (so the ball gets worse every time)
 *   - htmlspecialchars() to escape user input before printing it
 */

declare(strict_types=1);

/**
 * Open the session, but only once PHP is sure it has somewhere to put it.
 *
 * XAMPP points `session.save_path` at C:\xampp\tmp. If that folder is missing
 * or is not writable, session_start() fails and the reading counter quietly
 * resets itself on every click - the demo looks broken and nobody knows why.
 * So we check the folder first and fall back to the system temp folder.
 */
function startSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $savePath = (string) session_save_path();
    if ($savePath !== '' && (!is_dir($savePath) || !is_writable($savePath))) {
        $fallback = sys_get_temp_dir();
        if (is_dir($fallback) && is_writable($fallback)) {
            session_save_path($fallback);
        }
    }

    session_start();
}

/**
 * Load the prediction engine (fortune.php).
 *
 * Some Windows editors save files as "UTF-8 with BOM". PHP silently strips
 * that BOM from the *main* script, but NOT from a file it includes - so the
 * three invisible bytes would be printed into the page, and because
 * fortune.php opens with `declare(strict_types=1)` they would also raise a
 * fatal error: "strict_types declaration must be the very first statement in
 * the script". We look for the BOM and load a cleaned copy when we find one.
 */
function loadFortuneEngine(string $path): void
{
    // The engine keeps its word lists in plain global variables. The require
    // happens inside this function, so they have to be declared global first -
    // otherwise they would be trapped in this function's scope and
    // buildReading() would not be able to find them.
    global $READINGS, $OMENS, $CURSES, $LUCKY_CHARM, $PORTENTS, $LUCKY_DAY;

    $source = file_get_contents($path);
    if ($source === false) {
        throw new RuntimeException('Could not read the prediction engine: ' . $path);
    }

    if (strncmp($source, "\xEF\xBB\xBF", 3) !== 0) {
        require $path;

        return;
    }

    // No extension needed: include/require do not care what the file is called.
    $clean = (string) tempnam(sys_get_temp_dir(), 'fortune_');
    file_put_contents($clean, substr($source, 3));
    register_shutdown_function(static function () use ($clean): void {
        @unlink($clean);
    });

    require $clean;
}

// Headers have to be sent before anything is printed.
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');

startSession();

loadFortuneEngine(__DIR__ . '/fortune.php');

/**
 * Escape anything that came from the user before it goes into the page.
 * Without this, a visitor could type <script> and break the demo.
 */
function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** @var array<int, string> $errors */
$errors = [];

/** @var string $name */
$name = '';

/** @var string $numberInput */
$numberInput = '';

/** @var int $favoriteNumber */
$favoriteNumber = 0;

/** @var bool $consent */
$consent = false;

/** @var array<string, mixed>|null $reading */
$reading = null;

// How many times has this visitor asked the ball a question?
$attempt = (int) ($_SESSION['attempts'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // ---- "Clean the Orb" button: wipe the counter and start over. ----
    if (isset($_POST['reset'])) {
        unset($_SESSION['attempts'], $_SESSION['last_reading']);
        $attempt = 0;
        $reading = null;
    } else {
        // ---- Grab the raw input from the form. ----
        // A visitor can post anything at all, so both fields are checked
        // before they are used. `name[]=x` arrives as an array, and casting
        // an array to a string would print "Array" and raise a PHP warning.
        $rawName = $_POST['name'] ?? '';
        $rawNumber = $_POST['favorite_number'] ?? '';

        // ---- The consent checkbox is a real boolean. ----
        // A browser does not send an unchecked box at all, so the presence of
        // the key IS the boolean. We check it on the server too, so the form
        // cannot be bypassed by hand.
        $consent = isset($_POST['consent']);

        if (!is_string($rawName) || !is_string($rawNumber)) {
            $errors[] = 'The orb only understands plain text. One value per field, please.';
        } else {
            $name = trim($rawName);
            $numberInput = trim($rawNumber);

            // ---- Validate it. The orb is rude about bad input. ----
            if ($name === '') {
                $errors[] = 'The orb refuses to work with a nameless person.';
            } elseif (textLength($name) > 40) {
                $errors[] = 'That name is too long. The orb has a 40 character limit, unlike your patience.';
            }

            if ($numberInput === '') {
                $errors[] = 'A favourite number is required. The orb is not making this up.';
            } elseif (!ctype_digit($numberInput)) {
                $errors[] = 'The favourite number must be whole digits. No letters, no pi, no vibes.';
            } else {
                $favoriteNumber = (int) $numberInput;
                if ($favoriteNumber > 9999) {
                    $errors[] = 'That number is too big for the orb. Keep it under 9999 or the crystal shatters.';
                    $favoriteNumber = 0;
                }
            }
        }

        if (!$consent) {
            $errors[] = 'You have to tick the box before the orb will speak. It has rules.';
        }

        // ---- If everything is fine, ask the engine for a reading. ----
        if (count($errors) === 0) {
            $attempt++;                       // the counter goes up
            $_SESSION['attempts'] = $attempt;  // and it is remembered

            // The reading shown last time is passed in so the ball does not
            // repeat itself, and the new one is remembered for next time.
            $reading = buildReading(
                $name,
                $favoriteNumber,
                $attempt,
                isset($_SESSION['last_reading']) ? (string) $_SESSION['last_reading'] : null
            );
            $_SESSION['last_reading'] = $reading['template'];
        }
    }
}

// Which mood is the ball in right now? (used for CSS classes and the meter)
$tier = $reading['tier'] ?? getTier($attempt);
$level = $reading['level'] ?? tierLevel($tier);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>The Fake Fortune Teller</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><circle cx='50' cy='50' r='44' fill='%236f5ada'/><circle cx='37' cy='34' r='13' fill='%23ffffff' fill-opacity='.65'/></svg>">
    <link rel="stylesheet" href="style.css">
</head>
<body class="orb-page orb-page--<?= e($tier) ?>">

<div class="sky" aria-hidden="true"></div>
<div class="orb-stage" aria-hidden="true">
    <div class="orb"></div>
</div>

<div class="layout">

    <header class="masthead">
        <p class="masthead__kicker">Est. 1337 &middot; unlicensed divination &middot; no refunds</p>
        <h1 class="masthead__title">
            <span class="masthead__word">The Fake</span>
            <span class="masthead__word masthead__word--em">Fortune Teller</span>
        </h1>
        <p class="masthead__sub">
            Feed the orb a name and a favourite number. It will reveal your future:
            roughly, in a haunted voice, and slightly worse every time you ask.
        </p>
    </header>

    <main class="panels">

        <!-- ============================ THE FORM ============================ -->
        <section class="panel panel--form">
            <h2 class="panel__heading">Consult the Orb</h2>

            <?php if (count($errors) > 0): ?>
                <ul class="errors" role="alert">
                    <?php foreach ($errors as $error): ?>
                        <li class="errors__item"><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <form class="form" method="post" action="index.php">
                <div class="form__field">
                    <label class="form__label" for="name">Your name</label>
                    <input class="form__input" type="text" id="name" name="name" maxlength="40"
                           value="<?= e($name) ?>" placeholder="e.g. Maria" autocomplete="off">
                </div>

                <div class="form__field">
                    <label class="form__label" for="favorite_number">Your favourite number</label>
                    <input class="form__input" type="text" id="favorite_number" name="favorite_number"
                           inputmode="numeric" maxlength="4"
                           value="<?= e($numberInput) ?>" placeholder="e.g. 7" autocomplete="off">
                    <p class="form__hint">Digits only. The orb is not a mathematician.</p>
                </div>

                <label class="form__check">
                    <input class="form__check__box" type="checkbox" name="consent" value="1" checked>
                    <span class="form__check__text">I accept that this reading is nonsense and my fate will be fine.</span>
                </label>

                <button class="btn btn--primary" type="submit">Reveal my future</button>
            </form>

            <form class="form form--reset" method="post" action="index.php">
                <button class="btn btn--ghost" type="submit" name="reset" value="1">Clean the orb (reset)</button>
            </form>

            <p class="counter">
                Readings so far in this session:
                <strong class="counter__value"><?= (int) $attempt ?></strong>
                <?php if ($attempt >= 4): ?>
                    <span class="counter__warn">&mdash; the orb is getting hot.</span>
                <?php endif; ?>
            </p>
        </section>

        <!-- ============================ THE READING ============================ -->
        <section class="panel panel--result">

            <?php if ($reading === null): ?>
                <!-- Empty state: no reading yet. -->
                <div class="empty">
                    <p class="empty__title">No prophecy yet.</p>
                    <p class="empty__text">
                        The orb is dark, cold and slightly damp. Give it a name and a number
                        and it will tell you something about your life.
                    </p>
                    <ul class="empty__list">
                        <li>It cannot actually see the future.</li>
                        <li>It can, however, see the <em>shape</em> of your future, which is round.</li>
                        <li>Ask too many times and it will start improvising.</li>
                    </ul>
                </div>
            <?php else: ?>
                <div class="result">

                    <div class="result__head">
                        <span class="badge badge--reading">Reading #<?= (int) $reading['attempt'] ?></span>
                        <span class="badge badge--tier">Mood: <?= e(strtoupper((string) $reading['tier'])) ?></span>
                    </div>

                    <div class="score">
                        <div class="score__number"><?= (int) $reading['score'] ?></div>
                        <div class="score__meta">
                            <span class="score__outof">out of 100</span>
                            <span class="score__verdict"><?= e((string) $reading['verdict']) ?></span>
                        </div>
                    </div>

                    <p class="result__subject">For <strong><?= e((string) $reading['possessedName']) ?></strong></p>

                    <blockquote class="quote"><?= e((string) $reading['reading']) ?></blockquote>

                    <p class="omen"><?= e((string) $reading['omen']) ?></p>

                    <?php if ($reading['curse'] !== null): ?>
                        <p class="curse"><span class="curse__label">Curse:</span> <?= e((string) $reading['curse']) ?></p>
                    <?php endif; ?>

                    <dl class="facts">
                        <div class="facts__row">
                            <dt class="facts__key">Lucky charm</dt>
                            <dd class="facts__val"><?= e((string) $reading['charm']) ?></dd>
                        </div>
                        <div class="facts__row">
                            <dt class="facts__key">Lucky day</dt>
                            <dd class="facts__val"><?= e((string) $reading['luckyDay']) ?></dd>
                        </div>
                        <div class="facts__row">
                            <dt class="facts__key">Unread messages</dt>
                            <dd class="facts__val">
                                <?= number_format((int) $reading['messages']['total']) ?>
                                <span class="facts__note">(<?= number_format((int) $reading['messages']['fromYou']) ?> are from you)</span>
                            </dd>
                        </div>
                        <div class="facts__row">
                            <dt class="facts__key">Favourite number</dt>
                            <dd class="facts__val"><?= (int) $favoriteNumber ?></dd>
                        </div>
                    </dl>

                    <div class="portents">
                        <p class="portents__heading">Portents the orb claims to have seen</p>
                        <ul class="portents__list">
                            <?php foreach ((array) $reading['portents'] as $portent): ?>
                                <li class="portents__item"><?= e((string) $portent) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>

                    <div class="chaos">
                        <p class="chaos__label">Chaos level</p>
                        <div class="meter" role="img" aria-label="Chaos level <?= (int) $level ?> of 4">
                            <?php for ($i = 1; $i <= 4; $i++): ?>
                                <?php $isOn = ($i <= (int) $level); ?>
                                <span class="meter__seg<?= $isOn ? ' is-on' : '' ?>"></span>
                            <?php endfor; ?>
                        </div>
                    </div>

                </div>
            <?php endif; ?>

        </section>
    </main>

    <footer class="footer">
        <p class="footer__note">
            Built with plain HTML and PHP. No frameworks, no databases, no prophecy.
        </p>
        <ul class="chips">
            <li class="chip">$_POST</li>
            <li class="chip">$_SESSION</li>
            <li class="chip">arrays</li>
            <li class="chip">foreach</li>
            <li class="chip">for loop</li>
            <li class="chip">while loop</li>
            <li class="chip">if / elseif / else</li>
            <li class="chip">switch</li>
            <li class="chip">functions</li>
            <li class="chip">array_rand()</li>
            <li class="chip">htmlspecialchars()</li>
        </ul>
    </footer>

</div>
</body>
</html>
