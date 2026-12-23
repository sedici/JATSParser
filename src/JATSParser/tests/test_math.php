<?php
/**
 * Formulas for PDF and EPUB: TeX to MathML and MathML to SVG. Usage: php test_math.php
 */
error_reporting(E_ALL & ~E_DEPRECATED);
require_once __DIR__ . '/../../../vendor/autoload.php';

use JATSParser\HTML\Formula;
use JATSParser\Math\MathmlToSvg;
use JATSParser\Math\TexToMathml;

$font = __DIR__ . '/../../../vendor/mpdf/mpdf/ttfonts/FreeSerif.ttf';
$failed = $passed = 0;
$check = function (string $name, $expected, $actual) use (&$failed, &$passed) {
	if ($expected === $actual) {
		$passed++;
		return;
	}
	$failed++;
	echo "FAIL: $name\n  expected: " . var_export($expected, true) . "\n  actual:   " . var_export($actual, true) . "\n";
};

// Every formula must be translated and drawn
$formulas = [
	'x=\frac{-b\pm\sqrt{b^2-4ac}}{2a}', '\sum_{i=1}^{n}x_i^2', '\int_{0}^{\infty}e^{-x^2}dx', '\lim_{x\to 0}\frac{\sin x}{x}=1',
	'\begin{pmatrix} a & b \\\\ c & d \end{pmatrix}', '\begin{bmatrix}1\\\\2\\\\3\\\\4\end{bmatrix}', 'f(x)=\begin{cases} 1, & \text{si } x\geq 0 \\\\ 0, & \text{si no} \end{cases}',
	'\hat{y}+\vec{v}+\overline{AB}+\widehat{ABC}+\dddot{x}', '\begin{aligned} a&=b \\\\ &=c \end{aligned}', 'P\left(A\middle|B\right)', '\binom{n}{k}={n \choose k}',
	'\underbrace{a+b}_{n}+\overbrace{x}^{2}', '\left\{\frac{a}{b}\right\}\left\langle\frac{a}{b}\right\rangle\left\|\frac{a}{b}\right.', '\mathbb{R}\mathcal{L}\mathfrak{g}\mathbf{x}\boldsymbol{\alpha}',
	'\sqrt[3]{x}', '\operatorname*{arg\,max}_{\theta} f', '\mathrm{H_2O}\xrightarrow{k}\mathrm{OH^-}', "f'(x)+f''(x)", '\boxed{E=mc^2}', 'a\not=b', '72{,}4\%', '\bigl(x\bigr)', '\displaystyle\sum_i x_i',
	'\text{año ñandú}', 'x^{\prime}', '{}_{6}^{14}\mathrm{C}', '\begin{array}{l|r} a & b \\\\ \hline c & d \end{array}',
];
foreach ($formulas as $tex) {
	foreach ([true, false] as $display) {
		$mathml = TexToMathml::convert($tex, $display);
		$check("$tex translated", true, $mathml !== null);
		if ($mathml === null) continue;
		$drawing = MathmlToSvg::convert($mathml, $font);
		$check("$tex drawn", true, $drawing !== null && $drawing['width'] > 0.3 && $drawing['height'] > 0.3 && simplexml_load_string($drawing['svg']) !== false);
	}
}

// What is not known is not translated
foreach (['\ce{H2O}', '\frac{a}', 'a^b^c', '\left(a', '{a', 'a}', '\begin{foo}a\end{foo}', '', '\text{\alpha}'] as $tex) {
	$check("$tex rejected", null, TexToMathml::convert($tex));
}

$content = fn (string $tex, bool $display = false) => preg_replace('/^<math[^>]*><semantics><mrow>|<\/mrow><annotation.*$/s', '', TexToMathml::convert($tex, $display));
$check('scripts', '<msubsup><mi>x</mi><mi>i</mi><mn>2</mn></msubsup>', $content('x_i^2'));
$check('decimal comma', '<mn>3,14</mn>', $content('3{,}14'));
$check('digit as script', '<msup><mi>x</mi><mn>1</mn></msup><mn>2</mn>', $content('x^12'));
$check('limits of a sum in its own line', true, strpos($content('\sum_i x', true), '<munder>') === 0);
$check('limits of a sum in the text', true, strpos($content('\sum_i x', false), '<msub>') === 0);
$check('escaped characters', '<mi>a</mi><mo>&lt;</mo><mi>b</mi>', $content('a<b'));
$check('character that is not in the font', null, MathmlToSvg::convert('<math xmlns="http://www.w3.org/1998/Math/MathML"><mtext>漢</mtext></math>', $font));

// HTML of the article
$html = '<html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body><div class="disp-formula" id="eq1"><span class="formula-tex">\[a\]</span><span class="formula-label">(1)</span></div><p><span class="formula-tex">\(\ce{x}\)</span></p></body></html>';
$dom = new DOMDocument();
$dom->loadHTML($html);
Formula::prepareForPrint($dom, $font);
$xpath = new DOMXPath($dom);
$check('PDF: image with alternative text', 'a', $xpath->evaluate('string(//div[@id="eq1"]//td[2]/img/@alt)'));
$check('PDF: number at the right', '(1)', $xpath->evaluate('string(//div[@id="eq1"]//td[3])'));
$check('PDF: source of an unknown formula', '\ce{x}', $xpath->evaluate('string(//p)'));
$dom->loadHTML($html);
Formula::prepareForPrint($dom);
$check('EPUB: MathML', 1.0, (new DOMXPath($dom))->evaluate('count(//div[@id="eq1"]/math)'));

echo "$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
