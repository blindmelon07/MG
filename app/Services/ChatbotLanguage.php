<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Turns a kiosk question, in English, Filipino (Tagalog) or a mix of both
 * and often typed quickly, into "concepts" the chatbot can match on.
 *
 * Each concept is the words that would mean the same thing to the matcher:
 * "matrikula" becomes [matrikula, tuition, fee, fees], so it meets an FAQ
 * written in English. Filler words in either language are dropped, Tagalog
 * verb affixes are taken off ("magbabayad" → "bayad"), text-speak is spelled
 * out ("pano" → "paano"), and a misspelled word is corrected to the nearest
 * word the school's content actually uses ("regstrar" → "registrar").
 */
class ChatbotLanguage
{
    /** @var list<string> */
    private const ENGLISH_STOPWORDS = [
        'a', 'an', 'the', 'is', 'are', 'was', 'were', 'be', 'been', 'being',
        'do', 'does', 'did', 'i', 'you', 'he', 'she', 'it', 'we', 'they',
        'my', 'your', 'his', 'her', 'its', 'our', 'their', 'what', 'when',
        'where', 'who', 'why', 'how', 'which', 'can', 'could', 'would',
        'should', 'will', 'shall', 'of', 'in', 'on', 'at', 'to', 'for',
        'and', 'or', 'but', 'with', 'about', 'this', 'that', 'these',
        'those', 'me', 'us', 'them', 'please', 'tell', 'know', 'there',
        'hello', 'thanks', 'thank', 'any', 'some', 'have', 'has', 'get',
        'need', 'want', 'from', 'here', 'just', 'also', 'like',
    ];

    /** @var list<string> */
    private const FILIPINO_STOPWORDS = [
        'ang', 'ng', 'nang', 'sa', 'si', 'ni', 'kay', 'mga', 'ay', 'at',
        'na', 'pa', 'po', 'opo', 'ba', 'ko', 'ako', 'ka', 'mo', 'ikaw',
        'kayo', 'kami', 'tayo', 'sila', 'siya', 'niya', 'nila', 'namin',
        'natin', 'ninyo', 'ano', 'anong', 'saan', 'nasaan', 'paano',
        'kailan', 'sino', 'bakit', 'ilan', 'dito', 'doon', 'diyan', 'yung',
        'iyong', 'yun', 'iyon', 'ito', 'iyan', 'lang', 'lamang', 'din',
        'rin', 'naman', 'nga', 'kasi', 'kung', 'para', 'may', 'mayroon',
        'meron', 'gusto', 'gustong', 'pwede', 'puwede', 'pwedeng', 'paki',
        'pakisabi', 'salamat', 'sana', 'ninyo', 'inyo', 'akin', 'atin',
        'kanila', 'kaniya', 'yan', 'eto', 'ganito', 'ganun', 'ganoon',
        'pala', 'talaga', 'nyo', 'niyo', 'kayong', 'tanong', 'magtanong',
        // Verb prefixes typed apart from their word ("mag enroll").
        'mag', 'nag', 'pag', 'magpa', 'nagpa', 'makapag', 'maka', 'ipa',
        'ung', 'yong', 'kc', 'ksi', 'pra', 'nlng',
    ];

    /**
     * Text-speak and shortened spellings people type on a kiosk or phone.
     *
     * @var array<string, string>
     */
    private const ALIASES = [
        'pls' => 'please', 'plz' => 'please', 'u' => 'you', 'ur' => 'your',
        'wat' => 'what', 'wut' => 'what', 'wer' => 'where', 'whr' => 'where',
        'wre' => 'where', 'hw' => 'how', 'wen' => 'when', 'hi' => 'hello',
        'pano' => 'paano', 'panu' => 'paano', 'pnu' => 'paano',
        'san' => 'saan', 'saan2' => 'saan', 'nsan' => 'nasaan',
        'anu' => 'ano', 'anung' => 'anong', 'cnu' => 'sino', 'snu' => 'sino',
        'kelan' => 'kailan', 'kilan' => 'kailan', 'pde' => 'pwede',
        'pwd' => 'pwede', 'pede' => 'pwede', 'd2' => 'dito', 'jan' => 'diyan',
        'dun' => 'doon', 'nyan' => 'niyan', 'lng' => 'lang', 'dn' => 'din',
        'rn' => 'rin', 'nmn' => 'naman', 'tlga' => 'talaga', 'tnx' => 'thanks',
        'ty' => 'thanks', 'enrol' => 'enroll', 'enrolment' => 'enrollment',
        'sched' => 'schedule', 'sked' => 'schedule', 'info' => 'information',
    ];

    /**
     * Filipino (and Taglish) words for what kiosk visitors ask about, with
     * the English words the school's content uses for the same thing.
     *
     * @var array<string, list<string>>
     */
    private const SYNONYMS = [
        // Paying and fees
        'bayad' => ['payment', 'pay', 'fee', 'fees', 'cashier'],
        'bayaran' => ['payment', 'pay', 'fee', 'fees', 'cashier'],
        'pagbabayad' => ['payment', 'pay', 'fee', 'fees', 'cashier'],
        'matrikula' => ['tuition', 'fee', 'fees'],
        'presyo' => ['price', 'cost', 'fee', 'fees'],
        'halaga' => ['price', 'cost', 'fee', 'fees', 'amount'],
        'magkano' => ['price', 'cost', 'fee', 'fees', 'amount'],
        'kahera' => ['cashier'],
        'kahero' => ['cashier'],
        // Enrollment and records
        'enroll' => ['enrollment', 'enrolment', 'registration'],
        'enrollment' => ['enroll', 'registration'],
        'patala' => ['enroll', 'enrollment', 'registration'],
        'pagpapatala' => ['enroll', 'enrollment', 'registration'],
        'rehistrar' => ['registrar'],
        'rekisito' => ['requirements', 'requirement'],
        'kailangan' => ['requirements', 'requirement', 'needed'],
        'dokumento' => ['documents', 'document', 'papers'],
        'papeles' => ['documents', 'document', 'papers'],
        'sertipiko' => ['certificate', 'certification'],
        'rekord' => ['records', 'record', 'transcript'],
        'talaan' => ['records', 'record', 'transcript'],
        'iskolar' => ['scholarship', 'scholar'],
        'iskolarsip' => ['scholarship'],
        'iskolarship' => ['scholarship'],
        // Classes and school life
        'klase' => ['class', 'classes'],
        'pasok' => ['class', 'classes', 'school'],
        'pasukan' => ['opening', 'classes', 'entrance'],
        'iskedyul' => ['schedule'],
        'oras' => ['hours', 'time', 'schedule'],
        'guro' => ['teacher', 'teachers', 'faculty', 'instructor'],
        'titser' => ['teacher', 'teachers', 'faculty'],
        'estudyante' => ['student', 'students'],
        'magaaral' => ['student', 'students'],
        'paaralan' => ['school'],
        'eskwelahan' => ['school'],
        'iskul' => ['school'],
        'kolehiyo' => ['college'],
        'pagsusulit' => ['exam', 'exams', 'examination'],
        'eksamen' => ['exam', 'exams', 'examination'],
        'marka' => ['grades', 'grade'],
        'grado' => ['grades', 'grade'],
        'uniporme' => ['uniform', 'dress', 'attire'],
        'damit' => ['attire', 'dress', 'clothing', 'uniform'],
        'kasuotan' => ['attire', 'dress', 'clothing', 'uniform'],
        'sapatos' => ['shoes'],
        'buhok' => ['hair', 'haircut'],
        'huli' => ['late', 'tardiness', 'tardy'],
        'nahuli' => ['late', 'tardiness', 'tardy'],
        'liban' => ['absence', 'absent', 'absences'],
        'lumiban' => ['absence', 'absent', 'absences'],
        'patakaran' => ['policy', 'policies', 'rules'],
        'alituntunin' => ['rules', 'policy', 'guidelines'],
        'tuntunin' => ['rules', 'policy', 'guidelines'],
        'regulasyon' => ['regulation', 'regulations', 'rules'],
        'parusa' => ['sanction', 'sanctions', 'penalty'],
        'bawal' => ['prohibited', 'not allowed', 'forbidden'],
        // People and offices
        'opisina' => ['office'],
        'tanggapan' => ['office'],
        'punongguro' => ['principal'],
        'prinsipal' => ['principal'],
        'dekano' => ['dean'],
        'direktor' => ['director'],
        'nars' => ['nurse', 'clinic'],
        'doktor' => ['doctor', 'clinic'],
        'tulong' => ['help', 'assistance'],
        'gabay' => ['guidance', 'guide'],
        'telepono' => ['phone', 'telephone', 'contact'],
        'numero' => ['number', 'phone', 'contact'],
        // Places on campus
        'aklatan' => ['library'],
        'silidaklatan' => ['library'],
        'librari' => ['library'],
        'klinika' => ['clinic'],
        'banyo' => ['restroom', 'restrooms', 'toilet', 'comfort'],
        'palikuran' => ['restroom', 'restrooms', 'toilet', 'comfort'],
        'kubeta' => ['restroom', 'restrooms', 'toilet', 'comfort'],
        'cr' => ['restroom', 'restrooms', 'toilet', 'comfort'],
        'kantina' => ['canteen', 'cafeteria'],
        'kainan' => ['canteen', 'cafeteria'],
        'gusali' => ['building'],
        'silid' => ['room', 'classroom'],
        'kwarto' => ['room', 'classroom'],
        'kuwarto' => ['room', 'classroom'],
        'kapilya' => ['chapel'],
        'simbahan' => ['chapel', 'church'],
        'misa' => ['mass', 'chapel'],
        'himnasyo' => ['gymnasium', 'gym'],
        'laboratoryo' => ['laboratory', 'lab'],
        'kompyuter' => ['computer', 'computers'],
        'tarangkahan' => ['gate'],
        'labasan' => ['exit'],
        'paradahan' => ['parking'],
        // Events and news
        'kaganapan' => ['event', 'events', 'activity'],
        'okasyon' => ['event', 'events', 'occasion'],
        'aktibidad' => ['activity', 'activities', 'event'],
        'anunsyo' => ['announcement', 'announcements', 'news'],
        'anunsiyo' => ['announcement', 'announcements', 'news'],
        'balita' => ['news', 'announcement', 'announcements'],
        'patalastas' => ['announcement', 'announcements', 'notice'],
        'bakasyon' => ['break', 'vacation', 'holiday'],
        'piyesta' => ['holiday', 'feast', 'fiesta'],
        'suspensyon' => ['suspension', 'suspended'],
        'pagdiriwang' => ['celebration', 'event'],
        'pagtatapos' => ['graduation'],
        'gradwasyon' => ['graduation'],
        'nawala' => ['lost', 'found'],
        // Asking to see, find or read something
        'tingnan' => ['check', 'see', 'view'],
        'makita' => ['check', 'see', 'view'],
        'makikita' => ['check', 'see', 'view'],
        'silipin' => ['check', 'see', 'view'],
        'hanapin' => ['find', 'search', 'locate'],
        'mahanap' => ['find', 'search', 'locate'],
        'makahanap' => ['find', 'search', 'locate'],
        'basahin' => ['read'],
        'mabasa' => ['read'],
    ];

    /**
     * Words that are Filipino and never English, for telling which language
     * a question is in ("at", "may" and "a" are both).
     *
     * @var list<string>
     */
    private const NOT_FILIPINO_MARKERS = ['at', 'may', 'a', 'i', 'na', 'pa', 'ka', 'ay', 'enroll', 'enrollment', 'cr', 'librari'];

    /**
     * Tagalog verb prefixes, longest first, as in "makapag-enroll",
     * "magpapa-enroll" or "nagbabayad".
     *
     * @var list<string>
     */
    private const PREFIXES = [
        'makapag', 'makipag', 'nakapag', 'nakipag', 'magpa', 'nagpa',
        'mag', 'nag', 'pag', 'maka', 'naka', 'ipa', 'pa', 'ma', 'na', 'i',
    ];

    /**
     * The question's concepts, each a list of words that count as a match.
     *
     * @param  array<string, true>  $vocabulary  words the school's content uses, to correct typos against
     * @return list<list<string>>
     */
    public static function concepts(string $text, array $vocabulary = []): array
    {
        $concepts = [];
        $seen = [];

        foreach (self::tokens($text) as $token) {
            $word = self::root($token, $vocabulary);

            if ($word === null) {
                continue;
            }

            $word = self::correct($word, $vocabulary);

            if (isset($seen[$word])) {
                continue;
            }

            $seen[$word] = true;
            $concepts[] = self::alternatives($word);
        }

        return $concepts;
    }

    /**
     * Whether the question is in Filipino or Taglish rather than English:
     * it has more Filipino words than English filler words.
     * "Magkano ang tuition fee?" is; "How much is the tuition po?" isn't.
     */
    public static function isFilipino(string $text): bool
    {
        $filipino = 0;
        $english = 0;

        foreach (self::tokens($text) as $token) {
            $token = self::ALIASES[$token] ?? $token;

            if (in_array($token, self::ENGLISH_STOPWORDS, true)) {
                $english++;
            } elseif (self::isFilipinoWord($token)) {
                $filipino++;
            }
        }

        return $filipino > 0 && $filipino >= $english;
    }

    private static function isFilipinoWord(string $token): bool
    {
        if (in_array($token, self::NOT_FILIPINO_MARKERS, true)) {
            return false;
        }

        if (in_array($token, self::FILIPINO_STOPWORDS, true) || isset(self::SYNONYMS[$token])) {
            return true;
        }

        // "magbayad", "nagbabayad": a Tagalog verb form of a known word.
        $root = self::root($token, []);

        return $root !== null && $root !== $token && isset(self::SYNONYMS[$root]) && ! in_array($root, self::NOT_FILIPINO_MARKERS, true);
    }

    /**
     * Every word in the text and its translations, for building the
     * vocabulary typos are corrected against.
     *
     * @return array<string, true>
     */
    public static function vocabulary(string ...$texts): array
    {
        $words = [];

        foreach ($texts as $text) {
            foreach (self::concepts($text) as $alternatives) {
                foreach ($alternatives as $word) {
                    $words[$word] = true;
                }
            }
        }

        return $words;
    }

    /**
     * Lowercase ASCII words, with Tagalog hyphenation kept for now
     * ("mag-enroll") and stretched letters squeezed ("pooo" → "po").
     *
     * @return list<string>
     */
    private static function tokens(string $text): array
    {
        $text = strtolower(Str::ascii($text));
        $text = preg_replace('/([a-z])\1{2,}/', '$1', $text) ?? $text;

        preg_match_all('/[a-z0-9]+(?:-[a-z0-9]+)*/', $text, $matches);

        $tokens = [];

        foreach ($matches[0] as $token) {
            if (! str_contains($token, '-')) {
                $tokens[] = $token;

                continue;
            }

            $joined = str_replace('-', '', $token);
            $parts = explode('-', $token);

            // "silid-aklatan", "punong-guro": one word.
            if (isset(self::SYNONYMS[$joined])) {
                $tokens[] = $joined;
            } elseif (in_array($parts[0], self::PREFIXES, true) || in_array($parts[0], ['magpapa', 'nagpapa', 'makapagpa'], true)) {
                // "mag-enroll", "magpa-enroll": the English root.
                $tokens[] = implode('', array_slice($parts, 1));
            } else {
                array_push($tokens, ...$parts);
            }
        }

        return $tokens;
    }

    /**
     * The word to match on, or null when it carries no meaning.
     *
     * @param  array<string, true>  $vocabulary
     */
    private static function root(string $token, array $vocabulary): ?string
    {
        $token = self::ALIASES[$token] ?? $token;

        if (in_array($token, self::ENGLISH_STOPWORDS, true) || in_array($token, self::FILIPINO_STOPWORDS, true)) {
            return null;
        }

        if (isset(self::SYNONYMS[$token]) || isset($vocabulary[$token])) {
            return $token;
        }

        // "nagbabayad" → "babayad" → "bayad"; "magpapaenroll" → "enroll".
        foreach (self::PREFIXES as $prefix) {
            if (! str_starts_with($token, $prefix) || strlen($token) - strlen($prefix) < 4) {
                continue;
            }

            $rest = substr($token, strlen($prefix));

            foreach ([$rest, self::unreduplicate($rest)] as $candidate) {
                $candidate = self::ALIASES[$candidate] ?? $candidate;

                if (isset(self::SYNONYMS[$candidate]) || isset($vocabulary[$candidate])) {
                    return $candidate;
                }
            }
        }

        $unreduplicated = self::unreduplicate($token);

        if (isset(self::SYNONYMS[$unreduplicated]) || isset($vocabulary[$unreduplicated])) {
            return $unreduplicated;
        }

        // Short words carry little meaning unless they're known ("cr", "id").
        return strlen($token) >= 3 ? $token : null;
    }

    /**
     * Drops a repeated first syllable, as Tagalog does for tense:
     * "babayad" → "bayad", "papaenroll" → "paenroll".
     */
    private static function unreduplicate(string $word): string
    {
        if (strlen($word) >= 6 && substr($word, 0, 2) === substr($word, 2, 2)) {
            return substr($word, 2);
        }

        return $word;
    }

    /**
     * The nearest known word for a misspelled one: one letter off for
     * words of 5 to 7 letters, two for longer ones. Short words are left
     * alone, since a one-letter change makes a different short word.
     *
     * @param  array<string, true>  $vocabulary
     */
    private static function correct(string $word, array $vocabulary): string
    {
        if (isset(self::SYNONYMS[$word]) || isset($vocabulary[$word]) || ctype_digit($word)) {
            return $word;
        }

        $length = strlen($word);
        $allowed = $length >= 8 ? 2 : ($length >= 5 ? 1 : 0);

        if ($allowed === 0) {
            return $word;
        }

        $best = $word;
        $bestDistance = $allowed + 1;

        foreach ([...array_keys(self::SYNONYMS), ...array_keys($vocabulary)] as $known) {
            $known = (string) $known;

            if (abs(strlen($known) - $length) > $allowed || strlen($known) < 4) {
                continue;
            }

            $distance = levenshtein($word, $known);

            if ($distance < $bestDistance) {
                $best = $known;
                $bestDistance = $distance;
            }
        }

        return $best;
    }

    /**
     * The word, its singular, and its translations.
     *
     * @return list<string>
     */
    private static function alternatives(string $word): array
    {
        $words = [$word, ...(self::SYNONYMS[$word] ?? [])];

        // "hours" meets "hour", "classes" meets "class".
        foreach ($words as $w) {
            if (strlen($w) > 4 && str_ends_with($w, 'es') && ! str_ends_with($w, 'sses')) {
                $words[] = substr($w, 0, -2);
            }

            if (strlen($w) > 3 && str_ends_with($w, 's') && ! str_ends_with($w, 'ss')) {
                $words[] = substr($w, 0, -1);
            }
        }

        // Multi-word translations ("not allowed") aren't single tokens.
        return array_values(array_unique(array_filter($words, fn (string $w): bool => ! str_contains($w, ' '))));
    }
}
