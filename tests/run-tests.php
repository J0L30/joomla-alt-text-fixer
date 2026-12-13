<?php

/**
 * Plain-PHP test runner for the pure logic of Lycorax Alt Text Fixer (no Joomla needed).
 * Ported from the WordPress plugin's RulesTest / RulesV11Test, plus Joomla-specific HTML cases.
 *
 * Run: php tests/run-tests.php
 *
 * @package     Lycorax Alt Text Fixer
 * @copyright   (C) 2026 Youssef Ferri, Lycorax Technologies
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\define('_JEXEC', 1);

$dir = dirname(__DIR__) . '/src/com_lycoraxalt/admin/src/Helper/';
require $dir . 'Rules.php';
require $dir . 'Evaluator.php';
require $dir . 'HtmlImages.php';

use Lycorax\Component\Lycoraxalt\Administrator\Helper\Evaluator;
use Lycorax\Component\Lycoraxalt\Administrator\Helper\HtmlImages;
use Lycorax\Component\Lycoraxalt\Administrator\Helper\Rules;

$pass = 0;
$fail = 0;

function check(string $name, $expected, $actual): void
{
    global $pass, $fail;

    if ($expected === $actual) {
        $pass++;

        return;
    }

    $fail++;
    echo "FAIL: $name\n  expected: " . var_export($expected, true) . "\n  actual:   " . var_export($actual, true) . "\n";
}

function has(string $name, string $needle, array $list): void
{
    check($name, true, in_array($needle, $list, true));
}

function hasNot(string $name, string $needle, array $list): void
{
    check($name, false, in_array($needle, $list, true));
}

// ---------------------------------------------------------------- Issues (from RulesTest)
check('missing empty', ['missing'], Rules::altIssues(''));
check('missing spaces', ['missing'], Rules::altIssues("  \n "));
check('missing tags only', ['missing'], Rules::altIssues('<span></span>'));

foreach (['image', 'Photo', 'produit', 'صورة', 'منتج', 'IMG_1234'] as $a) {
    has("generic $a", 'generic', Rules::altIssues($a));
}

has('filename DSC', 'filename', Rules::altIssues('DSC_0042.jpg'));
has('filename underscores', 'filename', Rules::altIssues('red_shoe_front'));
has('alt copied from file', 'filename', Rules::altIssues('Mothman Front', '', [], 'images/2026/Mothman_Front.avif#joomlaImage://local-images/2026/Mothman_Front.avif?width=300&height=300'));
check('good EN alt', [], Rules::altIssues('Red leather sneakers, side view', 'Sneakers', ['other' => 3], 'shoe.jpg'));
check('good AR alt', [], Rules::altIssues('حذاء جلدي أحمر، منظر جانبي'));
check('good FR alt', [], Rules::altIssues('Théière marocaine en argent, vue de face'));

$out = Rules::altIssues('Blue Mug', 'Blue mug', ['blue mug' => 4]);
has('duplicate', 'duplicate', $out);
has('title_only', 'title_only', $out);
hasNot('title_only needs duplicates', 'title_only', Rules::altIssues('Blue Mug', 'Blue mug', []));
has('too long', 'too_long', Rules::altIssues(str_repeat('word ', 30)));
has('prefix EN', 'redundant_prefix', Rules::altIssues('Image of a red bike on a hill'));
has('prefix FR', 'redundant_prefix', Rules::altIssues('Photo de la plage de Taghazout'));
has('prefix AR', 'redundant_prefix', Rules::altIssues('صورة لـ حذاء رياضي أبيض'));
check('entities decoded', 'Tom & Jerry mug', Rules::clean('Tom &amp; Jerry <b>mug</b>'));

// ---------------------------------------------------------------- Language
check('norm fr-FR', 'fr', Rules::normLang('fr-FR'));
check('norm ar-AA', 'ar', Rules::normLang('ar-AA'));
check('norm en-GB', 'en', Rules::normLang('en-GB'));
check('norm de-DE', null, Rules::normLang('de-DE'));
check('norm empty', null, Rules::normLang(''));

$arTitles = array_fill(0, 5, 'حذاء رياضي جلدي للرجال');
check('override wins', 'fr', Rules::detectLang('fr', 'ar-AA', $arTitles)['lang']);
check('override forced', true, Rules::detectLang('fr', 'ar-AA', $arTitles)['forced']);
check('locale fr', 'fr', Rules::detectLang('auto', 'fr-FR', $arTitles)['lang']);
check('arabic titles beat en-GB', 'ar', Rules::detectLang('auto', 'en-GB', $arTitles)['lang']);
check('en default', 'en', Rules::detectLang('auto', 'en-GB', ['Blue shirt'])['lang']);
check('unsupported locale', 'en', Rules::detectLang('auto', 'de-DE', [])['lang']);

check('alt lang AR title on FR site', 'ar', Rules::altLangFor('قميص قطني أزرق', 'fr'));
check('alt lang FR title on AR site', 'fr', Rules::altLangFor('Chemise en lin pour homme', 'ar'));
check('alt lang EN title on AR site', 'en', Rules::altLangFor('Linen shirt', 'ar'));
check('alt lang Latin title on FR site', 'fr', Rules::altLangFor('Blue shirt', 'fr'));
check('alt lang forced', 'fr', Rules::altLangFor('قميص قطني أزرق', 'fr', true));

check('text lang AR', 'ar', Rules::textLang('زيت الأركان الطبيعي', 'fr'));
check('text lang FR words', 'fr', Rules::textLang('Robe en coton pour femme', 'en'));
check('text lang FR accent', 'fr', Rules::textLang('Théière marocaine', 'en'));
check('text lang EN', 'en', Rules::textLang('Tea set for two', 'fr'));
check('text lang no clue FR', 'fr', Rules::textLang('Babouche', 'fr'));
check('text lang no clue AR site', 'en', Rules::textLang('Babouche', 'ar'));
check('text lang bad fallback', 'en', Rules::textLang('12345', 'xx'));

$mixed = Rules::detectLang('mixed', 'fr-FR', []);
check('mixed base', 'fr', $mixed['lang']);
check('mixed flag', true, $mixed['mixed']);
check('mixed not forced', false, $mixed['forced']);
check('mixed source', 'mixed', $mixed['source']);
check('auto keeps site lang', 'fr', Rules::altLangFor('Silver teapot for tea', 'fr'));
check('mixed follows name', 'en', Rules::altLangFor('Silver teapot for tea', 'fr', false, true));
check('forced beats mixed', 'fr', Rules::altLangFor('Silver teapot for tea', 'fr', true, true));

// ---------------------------------------------------------------- Angles, cap, file names
check('angle FR accent', 'BACK', Rules::angleFromFile('veste-arrière.jpg'));
check('angle FR cote', 'SIDE', Rules::angleFromFile('veste_cote.png'));
check('no angle in frontier', null, Rules::angleFromFile('frontier-landscape.jpg'));
check('angle joomla path', 'FRONT', Rules::angleFromFile('images/shop/balgha-front.webp#joomlaImage://local-images/shop/balgha-front.webp?width=800&height=800'));

$capped = Rules::cap(str_repeat('Handmade ', 20));
check('cap <= 125', true, mb_strlen($capped) <= 125);
check('cap word boundary', true, str_ends_with($capped, 'Handmade…'));
check('cap AR <= 125', true, mb_strlen(Rules::cap(str_repeat('سجاد ', 40))) <= 125);

foreach (['IMG_1234', 'DSC0042', 'WhatsApp Image 2026-10-01', 'Screenshot 2026', 'a1b2c3d4e5f6a7b8'] as $s) {
    check("looks like filename $s", true, Rules::looksLikeFilename($s));
}

check('real words not filename', false, Rules::looksLikeFilename('Blue ceramic vase'));

foreach ([
    'images/2026/IMG_1234.jpg', 'IMG_1234-1.jpg', 'DSC_0042-300x200.JPG', 'DSCN0042.jpg', 'PXL_20261001_101010123.jpg',
    'WhatsApp-Image-2026-10-01-at-10.22.33.jpeg', 'WhatsApp Image 2026-10-01 at 10.22.33 (1).jpeg', 'IMG-20261001-WA0001.jpg',
    'Screenshot_2026-10-01-10-22-33.png', 'image-2.png', 'unnamed.jpg', '3f2a9c1e4b5d6a7f8e9d.webp',
    '5f1c2b3a-1234-4abc-9def-0123456789ab.jpg', 'images/IMG_5521.jpg#joomlaImage://local-images/IMG_5521.jpg?width=10&height=10',
] as $f) {
    check("camera $f", true, Rules::isCameraFilename($f));
}

foreach (['berber-rug-red-front.jpg', 'tajine-plat-2.jpg', 'facade-decade.jpg', 'babouche-cuir.webp', ''] as $f) {
    check("not camera $f", false, Rules::isCameraFilename($f));
}

// ---------------------------------------------------------------- Suggestions
check('caption high', 'high', Rules::suggestMediaAlt(['caption' => 'Sunset over Essaouira harbour', 'title' => 'IMG_1'])['confidence']);
$m = Rules::suggestMediaAlt(['title' => 'Team photo at the 2026 meetup', 'src' => 'IMG_5521.jpg']);
check('title medium', ['Team photo at the 2026 meetup', 'medium'], [$m['alt'], $m['confidence']]);
$r = Rules::suggestMediaAlt(['title' => 'blue-ceramic-vase', 'src' => 'images/2026/blue-ceramic-vase.jpg']);
check('file words review', ['Blue ceramic vase', 'review'], [$r['alt'], $r['confidence']]);
check('camera no context manual', 'manual', Rules::suggestMediaAlt(['title' => 'IMG_5521', 'src' => 'IMG_5521.jpg'])['confidence']);
check('camera no context empty', '', Rules::suggestMediaAlt(['title' => 'IMG_5521', 'src' => 'IMG_5521.jpg'])['alt']);

$s = Rules::suggestMediaAlt(['src' => 'riad-courtyard-detail.jpg', 'title' => 'riad-courtyard-detail', 'parent_title' => 'رياض في مراكش'], 'ar');
check('AR uses parent title + AR angle, no Latin file words', 'رياض في مراكش - لقطة مقرّبة للتفاصيل', $s['alt']);
check('AR review', 'review', $s['confidence']);
check('AR no Latin letters', 0, preg_match('/[A-Za-z]/', $s['alt']));

$s = Rules::suggestMediaAlt(['src' => 'IMG_3311.jpg', 'parent_title' => 'Riad à Marrakech'], 'fr');
check('FR parent + label', 'Riad à Marrakech - image 1', $s['alt']);
$s = Rules::suggestMediaAlt(['src' => 'IMG_3311.jpg', 'parent_title' => 'Riad à Marrakech', 'position' => 3], 'en');
check('EN parent + position', 'Riad à Marrakech - image 3', $s['alt']);
$s = Rules::suggestMediaAlt(['src' => 'IMG_3311.jpg', 'parent_title' => 'رياض في مراكش', 'position' => 2], 'ar');
check('AR parent + AR label', 'رياض في مراكش - صورة 2', $s['alt']);

check('single letters manual', 'manual', Rules::suggestMediaAlt(['src' => 'logo-a.png', 'title' => 'logo-a'])['confidence']);
check('two words review', 'review', Rules::suggestMediaAlt(['src' => 'red-cup.png', 'title' => 'red-cup'])['confidence']);

// Heading rule
$html = '<h2>Our riads</h2><p>Text</p><h3 class="x">The <em>blue</em> courtyard</h3><figure><img src="images/2026/IMG_1.jpg" class="a"/></figure><h2>After</h2>';
check('heading before image', 'The blue courtyard', Rules::headingNear($html, ['<img src="images/2026/IMG_1.jpg" class="a"/>']));
check('heading needle absent', '', Rules::headingNear($html, ['nothing-here']));
check('heading only below', '', Rules::headingNear('<img src="a.jpg"/><h2>Below</h2>', ['<img src="a.jpg"/>']));
$s = Rules::suggestMediaAlt(['src' => 'IMG_1234.jpg', 'heading' => 'The blue courtyard', 'parent_title' => 'Our riads'], 'en');
check('heading beats parent', ['The blue courtyard', 'review'], [$s['alt'], $s['confidence']]);
$s = Rules::suggestMediaAlt(['src' => 'IMG_1234.jpg', 'heading' => 'The blue courtyard', 'caption' => 'Fountain in the courtyard'], 'en');
check('caption beats heading', ['Fountain in the courtyard', 'high'], [$s['alt'], $s['confidence']]);
$s = Rules::suggestMediaAlt(['src' => 'IMG_1234.jpg', 'heading' => 'الفناء الأزرق'], 'ar');
check('AR heading', 'الفناء الأزرق', $s['alt']);

check('deterministic', Rules::suggestMediaAlt(['src' => 'tajine-detail.jpg', 'parent_title' => 'Tajine en terre cuite'], 'fr'), Rules::suggestMediaAlt(['src' => 'tajine-detail.jpg', 'parent_title' => 'Tajine en terre cuite'], 'fr'));

// ---------------------------------------------------------------- Evaluator: what Fix all may touch
$lang = ['lang' => 'en', 'forced' => false];
$e    = Evaluator::evaluate(['alt' => null, 'src' => 'IMG_1.jpg', 'parent_title' => 'Our riads', 'heading' => 'The blue courtyard'], [], $lang);
check('no alt fixable', true, $e['fixable']);
check('no alt suggestion', 'The blue courtyard', $e['suggestion']);
check('camera hint', true, $e['camera']);
$e = Evaluator::evaluate(['alt' => '', 'src' => 'vase.jpg', 'caption' => 'Blue vase'], [], $lang);
check('empty alt fixable', true, $e['fixable']);
$e = Evaluator::evaluate(['alt' => 'IMG_5521', 'src' => 'IMG_5521.jpg', 'parent_title' => 'Our riads'], [], $lang);
check('camera alt fixable', true, $e['fixable']);
$e = Evaluator::evaluate(['alt' => 'Image of a red bike on a hill', 'src' => 'bike.jpg', 'caption' => 'Red bike'], [], $lang);
check('prefix not fixable (review by hand)', false, $e['fixable']);
check('prefix still reported', ['redundant_prefix'], $e['issues']);
$e = Evaluator::evaluate(['alt' => null, 'src' => 'IMG_1.jpg', 'decorative' => true, 'parent_title' => 'X page'], [], $lang);
check('decorative never fixable', false, $e['fixable']);
$e = Evaluator::evaluate(['alt' => null, 'src' => 'IMG_1.jpg'], [], $lang);
check('no honest context not fixable', false, $e['fixable']);
$e = Evaluator::evaluate(['alt' => 'Handwoven Berber rug in red and cream', 'src' => 'images/IMG_1234.webp'], [], $lang);
check('good alt on camera file: no issue', [], $e['issues']);
check('good alt on camera file: hint', true, $e['camera']);
check('good alt not fixable', false, $e['fixable']);
$e = Evaluator::evaluate(['alt' => null, 'src' => 'teapot-back.jpg', 'parent_title' => 'براد فضي'], [], ['lang' => 'fr', 'forced' => false]);
check('AR title on FR site gives AR alt', ['ar', 'براد فضي - منظر خلفي'], [$e['lang'], $e['suggestion']]);
$e = Evaluator::evaluate(['alt' => null, 'src' => 'teapot-back.jpg', 'parent_title' => 'Silver teapot for tea'], [], ['lang' => 'fr', 'forced' => false, 'mixed' => true]);
check('mixed EN title EN angle', ['en', 'Silver teapot for tea - back view'], [$e['lang'], $e['suggestion']]);
$e = Evaluator::evaluate(['alt' => null, 'src' => 'teapot-back.jpg', 'parent_title' => 'Théière en argent'], [], ['lang' => 'en', 'forced' => false, 'mixed' => true]);
check('mixed FR title FR angle', ['fr', 'Théière en argent - vue de dos'], [$e['lang'], $e['suggestion']]);
check('score', 75, Evaluator::score(4, 1));
check('score none', null, Evaluator::score(0, 0));

// ---------------------------------------------------------------- HTML: find, set, exact undo
$html = '<p>Hi</p><img src="images/IMG_1.jpg" width="10"><p>x</p><img class="a" alt=\'DSC_0042\' src="images/b.jpg" title="Blue \'vase\' alt=x"/><img src=images/c.png alt>';
$imgs = HtmlImages::find($html);
check('find count', 3, count($imgs));
check('find no alt', null, $imgs[0]['alt']);
check('find single-quoted alt', 'DSC_0042', $imgs[1]['alt']);
check('find title with alt= inside', "Blue 'vase' alt=x", $imgs[1]['title']);
check('find bare alt', '', $imgs[2]['alt']);
check('find unquoted src', 'images/c.png', $imgs[2]['src']);

$t0 = HtmlImages::setAlt($imgs[0]['tag'], 'Café "Le Bleu" & co');
check('insert alt escaped', '<img alt="Café &quot;Le Bleu&quot; &amp; co" src="images/IMG_1.jpg" width="10">', $t0);
check('read back exact', 'Café "Le Bleu" & co', HtmlImages::find($t0)[0]['alt']);
$t1 = HtmlImages::setAlt($imgs[1]['tag'], 'Blue vase');
check('replace alt, title untouched', '<img class="a" alt="Blue vase" src="images/b.jpg" title="Blue \'vase\' alt=x"/>', $t1);
check('remove alt', '<img src="images/IMG_1.jpg" width="10">', HtmlImages::setAlt($t0, null));
check('remove missing alt is no-op', $imgs[0]['tag'], HtmlImages::setAlt($imgs[0]['tag'], null));
$ar = HtmlImages::setAlt('<img src="x.jpg">', 'بلغة جلدية تقليدية، منظر أمامي');
check('arabic alt round trip', 'بلغة جلدية تقليدية، منظر أمامي', HtmlImages::find($ar)[0]['alt']);

// Simulated Fix then Undo on a whole article: bytes must come back identical.
$article = $html;
$written = [];

foreach ([0 => 'Blue courtyard', 1 => 'Blue vase', 2 => 'Red cup'] as $i => $alt) {
    $cur          = HtmlImages::find($article);
    $loc          = HtmlImages::locate($cur, $i, $cur[$i]['src']);
    $new          = HtmlImages::setAlt($cur[$loc]['tag'], $alt);
    $written[$i]  = ['orig' => $cur[$loc]['tag'], 'new' => $new, 'src' => $cur[$loc]['src'], 'alt' => $cur[$loc]['alt']];
    $article      = HtmlImages::replaceAt($article, $cur[$loc]['offset'], $cur[$loc]['tag'], $new);
}

check('fix changed article', true, $article !== $html);
check('fix kept text around', true, str_starts_with($article, '<p>Hi</p><img') && str_contains($article, '<p>x</p>'));

foreach ($written as $i => $w) {
    $cur = HtmlImages::find($article);
    $loc = HtmlImages::locate($cur, $i, $w['src']);
    $tag = $cur[$loc]['tag'];
    $new = $tag === $w['new'] ? $w['orig'] : HtmlImages::setAlt($tag, $w['alt']);
    $article = HtmlImages::replaceAt($article, $cur[$loc]['offset'], $tag, $new);
}

check('undo restores exact bytes', $html, $article);

// Undo after the owner edited the tag: only the alt goes back.
$edited = str_replace('width="10"', 'width="20"', HtmlImages::setAlt('<img src="a.jpg" width="10">', 'New'));
check('undo after manual edit removes alt only', '<img src="a.jpg" width="20">', HtmlImages::setAlt($edited, null));

// figcaption
$fig = '<figure><img src="a.jpg"><figcaption>Fountain <b>in</b> the riad</figcaption></figure><img src="b.jpg">';
$fi  = HtmlImages::find($fig);
check('figcaption', 'Fountain in the riad', HtmlImages::figcaption($fig, $fi[0]['offset']));
check('no figcaption outside figure', '', HtmlImages::figcaption($fig, $fi[1]['offset']));
check('decorative role', true, HtmlImages::find('<img src="a.jpg" role="presentation">')[0]['decorative']);
check('decorative aria', true, HtmlImages::find('<img src="a.jpg" aria-hidden="true">')[0]['decorative']);
check('locate moved image', 1, HtmlImages::locate(HtmlImages::find('<img src="n.jpg"><img src="a.jpg">'), 0, 'a.jpg'));
check('locate gone', null, HtmlImages::locate(HtmlImages::find('<img src="n.jpg">'), 0, 'a.jpg'));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
