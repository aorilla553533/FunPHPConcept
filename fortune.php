<?php
/**
 * fortune.php — The prediction engine of THE FAKE FORTUNE TELLER.
 *
 * Nothing in this file touches the database or the internet. It only receives
 * plain data (a name, a number, a counter) and returns ridiculous strings.
 *
 * PHP concepts demonstrated here:
 *   - Variables and arrays (indexed + associative)
 *   - foreach / for / while loops
 *   - if / elseif / else chains
 *   - switch statement
 *   - User-defined functions with type hints and return types
 *   - Random selection with array_rand()
 *   - String helpers (strtoupper, ucwords, str_repeat, strtr, number_format)
 */

declare(strict_types=1);

/**
 * The four moods of the crystal ball.
 * Every reading is a template string. The placeholders {name}, {number} and
 * {messages} are swapped for real values later by fillTemplate().
 *
 * The ball gets louder as you keep asking it questions.
 */
$READINGS = [
    // Tier 1 - calm and professional. Almost believable.
    'calm' => [
        "You will become rich, but only in Monopoly.",
        "Your future contains {messages} unread messages. All of them are from you.",
        "You will meet someone special... your next deadline.",
        "A great opportunity approaches. It is a free trial you will not cancel.",
        "Your lucky number is {number}. This surprises nobody, including the ball.",
        "You will travel far in the coming weeks. The furthest is the fridge.",
        "Success is in your future. Unfortunately, it is in your future.",
        "Someone will compliment your work today. It was autocorrect.",
    ],

    // Tier 2 - strange. The ball has noticed you.
    'weird' => [
        "Your fortune improves if you stop checking your fortune. You will not stop checking your fortune.",
        "A small animal has decided to believe in you. The animal was a bad decision.",
        "You will inherit money from a relative you never met. It is 3 pesos and a broken scooter.",
        "Your future contains {messages} unread messages, and one of them is your boss typing in lowercase.",
        "You will become famous for exactly 4 seconds. Make them count.",
        "The crystal ball showed me your future: it is mostly loading.",
        "Good news: you will not die this year. Bad news: I said 'this year' and we are running out of it.",
        "You will finally finish that project. It has been renamed 'Project Last' since 2019.",
    ],

    // Tier 3 - chaotic. The ball is now personally invested.
    'chaotic' => [
        "You will become rich, but only in Monopoly, and the bank will foreclose on Monopoly.",
        "Your future contains {messages} unread messages. One is from yourself, dated next Tuesday, and it is rude.",
        "You will meet someone special... your next deadline... and they will be deeply disappointed in you.",
        "A flock of {number} pigeons will review your life decisions. Their review will be harsh but fair.",
        "Your sign is 'do not open the fridge'. You will open the fridge. The fridge is not the problem.",
        "You will achieve everything you want, in a dream, where you are also a lamp.",
        "The future holds a promotion, a divorce and a sandwich. That order. You will not want the sandwich last.",
        "You will be remembered. Only by a mall Santa.",
    ],

    // Tier 4 - cursed. The ball has stopped pretending.
    'cursed' => [
        "You will become rich, but only in Monopoly, and the bank will foreclose on Monopoly.",
        "Your future contains {messages} unread messages. Every one is from you, and every one is slightly threatening.",
        "You will meet someone special... and it is a search result for 'the 4th word I will think tomorrow'.",
        "Time is running out. Not much time - just your 4 seconds of fame, and they are up. You peaked. Start over.",
        "Your spirit has left your body. It is in the fridge. You know which fridge. You opened it.",
        "Everything you fear will come true, because you asked a PHP script about it, and PHP believed you.",
        "You will live a long and happy life. Statistically, so does a screenshot of this prediction. Do not screenshot it.",
        "You are being watched. By 4 people. One of them is you, from the inside. Do not look down. Look elsewhere.",
    ],
];

/**
 * The little ominous footnote that appears under the reading.
 * The higher the tier, the worse the news.
 */
$OMENS = [
    'calm' => [
        "The ball fogs over for a moment and clears again.",
    ],
    'weird' => [
        "The ball fogs over and stays fogged. It was probably your fault.",
        "A faint smell of burnt toast comes from the ball. The toast is yours.",
        "The ball's reflection blinks. The reflection is not yours.",
    ],
    'chaotic' => [
        "The ball rolls slightly toward the door. The door does not open.",
        "Something inside the ball says your name backwards. It is not doing that anymore.",
        "The ball is now warm. The ball was never warm before.",
        "Three candles go out. The fourth one was never lit.",
    ],
    'cursed' => [
        "The ball has begun spelling your name in morse code. It is spelling something else.",
        "The ball is now answering questions you have not asked yet.",
        "The ball requests you do not describe its contents to anyone.",
        "The ball has stopped fogging and started listening.",
    ],
];

/**
 * A permanent curse that only the highest tier receives.
 */
$CURSES = [
    "Your wifi will drop exactly while you explain this project.",
    "One of your group members will forget their line. The ball saw it coming.",
    "The demo will work perfectly until the exact second you need it.",
    "Your battery will die at 4% during the live demo, and it was at 100% an hour ago.",
    "Someone will ask 'but what does it actually do?' and there will be no answer.",
];

/**
 * Lucky charms, independent of tier.
 */
$LUCKY_CHARM = [
    "a rubber duck with a tiny hat",
    "the receipt from your last meal",
    "a key to a door you do not own",
    "a single left shoe",
    "a spanner of unclear purpose",
    "the password written on a sticky note",
    "a plastic fork",
    "a broken watch that only shows 4:20",
];

/**
 * Portents are the small "signs" the ball claims it saw.
 * The code picks a random few of them and shows them in a list.
 */
$PORTENTS = [
    "a bird that was holding a receipt",
    "your reflection smiling one second late",
    "the number 4 appearing on a taxi you did not take",
    "a dog staring at a specific wall",
    "a smell of burnt toast with no source",
    "a phone that vibrated in an empty pocket",
    "your name spelled wrong on a receipt",
    "a crow holding one of your socks",
    "a clock that lost exactly one second",
    "a shadow that arrived before you did",
    "a sandwich that fell, but landed perfectly",
    "an elevator that went up on its own",
];

$LUCKY_DAY = [
    "Monday, because it has already happened and cannot get worse",
    "a day that does not exist on your calendar",
    "Thursday, the only day with a decent shape",
    "the 13th, obviously",
    "Saturday, but the good part of it",
    "the day you finally reply to this message",
];

/**
 * Count the characters in a string, correctly for multi-byte text.
 *
 * mbstring is used when it is available. If it is not, we fall back to a
 * UTF-8 aware regular expression so the app still runs on a bare PHP install
 * instead of dying with "Call to undefined function mb_strlen()".
 */
function textLength(string $value): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }

    $count = preg_match_all('/./us', $value);

    return $count === false ? strlen($value) : $count;
}

/**
 * Split a string into its individual characters, correctly for multi-byte text.
 *
 * Same idea as textLength(): mbstring first, a UTF-8 aware regex as the
 * fallback.
 *
 * @return array<int, string>
 */
function splitCharacters(string $value): array
{
    if (function_exists('mb_str_split')) {
        return mb_str_split($value);
    }

    $characters = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);

    return $characters === false ? str_split($value) : $characters;
}

/**
 * Pick one random item out of any pool.
 *
 * @param array<int, string> $pool
 */
function pickRandom(array $pool): string
{
    return $pool[array_rand($pool)];
}

/**
 * Pick a random item, but never the same one twice in a row.
 * The forbidden item is removed from the pool first, so the choice is
 * still random - it is just not a repeat of the last reading.
 *
 * @param array<int, string> $pool
 */
function pickRandomExcept(array $pool, ?string $forbidden): string
{
    if ($forbidden !== null && in_array($forbidden, $pool, true)) {
        $filtered = array_values(array_filter($pool, static function (string $item) use ($forbidden): bool {
            return $item !== $forbidden;
        }));

        if (count($filtered) > 0) {
            $pool = $filtered;
        }
    }

    return pickRandom($pool);
}

/**
 * Work out how "loud" the ball is today.
 * The counter grows every time the form is submitted, so the readings
 * get progressively more ridiculous.
 */
function getTier(int $attempt): string
{
    if ($attempt <= 1) {
        return 'calm';
    }
    if ($attempt <= 3) {
        return 'weird';
    }
    if ($attempt <= 6) {
        return 'chaotic';
    }

    return 'cursed';
}

/**
 * The tier also has a numeric level (1-4) used for the chaos meter.
 */
function tierLevel(string $tier): int
{
    switch ($tier) {
        case 'calm':
            return 1;
        case 'weird':
            return 2;
        case 'chaotic':
            return 3;
        default:
            return 4;
    }
}

/**
 * Replace {name}, {number} and {messages} inside a template.
 *
 * @param array<string, string|int> $vars
 */
function fillTemplate(string $template, array $vars): string
{
    return strtr($template, [
        '{name}' => (string) ($vars['name'] ?? 'Stranger'),
        '{number}' => (string) ($vars['number'] ?? 0),
        '{messages}' => (string) ($vars['messages'] ?? 0),
    ]);
}

/**
 * Work out a "fortune score" out of 100 from the favourite number.
 * The attempt counter is mixed in so the same number scores differently
 * on every reading.
 */
function fortuneScore(int $number, int $attempt): int
{
    $score = ($number * 7 + $attempt * 13) % 101;

    if ($score === 0) {
        $score = 100; // 0 out of 100 is confusing, and rude
    }

    return $score;
}

/**
 * Turn the score into a verdict with an if / elseif / else chain.
 */
function verdict(int $score): string
{
    if ($score >= 80) {
        return 'Legendary (and suspicious)';
    }
    if ($score >= 50) {
        return 'Acceptable. Probably fake.';
    }
    if ($score >= 20) {
        return 'Concerning.';
    }

    return 'Do not trust this. Or anything.';
}

/**
 * The ball slowly takes over the name it is given.
 */
function possessName(string $name, string $tier): string
{
    switch ($tier) {
        case 'calm':
            return ucwords($name);
        case 'weird':
            return strtoupper($name);
        case 'chaotic':
            // The name starts repeating itself.
            return ucwords(strtolower($name)) . ' ' . $name;
        default:
            // The name is written backwards, in reverse, like a haunted mirror.
            $letters = splitCharacters($name);
            return strtoupper(implode('', array_reverse($letters))) . ' ' . str_repeat('*', 3);
    }
}

/**
 * Count the unread messages and work out who sent them.
 * This is a real while loop with an if / else inside it.
 *
 * @return array{total: int, fromYou: int, fromStrangers: int}
 */
function tallyMessages(int $total): array
{
    $fromYou = 0;
    $fromStrangers = 0;
    $index = 0;

    while ($index < $total) {
        if ($index % 2 === 0) {
            $fromYou++;
        } else {
            $fromStrangers++;
        }
        $index++;
    }

    return [
        'total' => $total,
        'fromYou' => $fromYou,
        'fromStrangers' => $fromStrangers,
    ];
}

/**
 * Pick a handful of random portents out of the big list.
 *
 * @param array<int, string> $all
 * @return array<int, string>
 */
function pickPortents(array $all, int $howMany): array
{
    shuffle($all); // random order, then take the first few

    return array_slice($all, 0, $howMany);
}

/**
 * The main composer. Takes the user's details and returns everything the
 * page needs to display, as one associative array.
 *
 * @param string|null $avoid the reading that was shown last time (so it is not repeated)
 * @return array<string, mixed>
 */
function buildReading(string $name, int $number, int $attempt, ?string $avoid = null): array
{
    global $READINGS, $OMENS, $CURSES, $LUCKY_CHARM, $PORTENTS, $LUCKY_DAY;

    $tier = getTier($attempt);
    $level = tierLevel($tier);

    // How many unread messages the ball claims to have seen.
    $messageTotal = ($number * 3) + random_int(1, 17);
    if ($level >= 3) {
        $messageTotal = $messageTotal * 2; // chaos mode multiplies the bad news
    }
    $messages = tallyMessages($messageTotal);

    $vars = [
        'name' => possessName($name, $tier),
        'number' => $number,
        'messages' => number_format($messages['total']),
    ];

    // The reading itself, the omen and (at the top tier) the curse.
    $template = pickRandomExcept($READINGS[$tier], $avoid);
    $reading = fillTemplate($template, $vars);
    $omen = fillTemplate(pickRandom($OMENS[$tier]), $vars);
    $curse = ($level >= 4) ? pickRandom($CURSES) : null;

    // The score is worked out once and reused for the verdict.
    $score = fortuneScore($number, $attempt);

    return [
        'tier' => $tier,
        'level' => $level,
        'attempt' => $attempt,
        'possessedName' => $vars['name'],
        'template' => $template,
        'reading' => $reading,
        'omen' => $omen,
        'curse' => $curse,
        'score' => $score,
        'verdict' => verdict($score),
        'charm' => pickRandom($LUCKY_CHARM),
        'luckyDay' => pickRandom($LUCKY_DAY),
        'messages' => $messages,
        'portents' => pickPortents($PORTENTS, 3),
    ];
}
