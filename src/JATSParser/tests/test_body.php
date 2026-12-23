<?php
/**
 * HTML of epigraphs, footnotes, headings and alternative texts. Usage: php test_body.php
 */
error_reporting(E_ALL & ~E_DEPRECATED);
require_once __DIR__ . '/../../../vendor/autoload.php';

$jats = '<article xmlns:xlink="http://www.w3.org/1999/xlink"><front/><body><disp-quote content-type="epigraph"><p>El río no vuelve.</p><attrib>Ana Pérez</attrib></disp-quote>'
	. '<sec id="s1"><title>Suelos &amp; <italic>agua</italic><xref ref-type="fn" rid="fn1" id="x1">1</xref></title><p>Un <strike>texto</strike></p>'
	. '<fig id="fig1"><caption><title>Sitios</title></caption><graphic xlink:href="a.png"><alt-text>Mapa "azul"</alt-text></graphic></fig><fig id="fig2"><caption><title>Otros</title></caption><graphic xlink:href="b.png"/></fig>'
	. '<disp-quote><p>Cita</p></disp-quote></sec></body><back><fn-group><fn id="fn1"><label>1</label><p>Uno <italic>dos <bold>tres</bold></italic> &amp; <ext-link xlink:href="https://example.org/?a=1&amp;b=2">e</ext-link></p>'
	. '<p>Otro <inline-formula><tex-math>x&lt;2</tex-math></inline-formula> <xref ref-type="bibr" rid="bib1" id="x3">1</xref></p></fn></fn-group></back></article>';
$file = tempnam(sys_get_temp_dir(), 'jats');
file_put_contents($file, $jats);
$html = new JATSParser\HTML\Document(new JATSParser\Body\Document($file));
unlink($file);
$xpath = new DOMXPath($html);
$source = new DOMDocument();
$source->loadXML($jats);
$note = JATSParser\HTML\Footnote::getContent($source->getElementsByTagName('fn')->item(0));

$failed = 0;
foreach ([
	'epigraph' => ['Ana Pérez', $xpath->evaluate('string(//blockquote[@class="epigraph"]/cite)')],
	'block quotation' => ['Cita', $xpath->evaluate('string(//blockquote[not(@class)])')],
	'heading with format and a note' => ['Suelos & agua1', $xpath->evaluate('string(//h2[i][a[@class="fn"]])')],
	'strikethrough' => ['texto', $xpath->evaluate('string(//p/s)')],
	'alternative text' => ['Mapa "azul"', $xpath->evaluate('string(//img[@src="a.png"]/@alt)')],
	'title of the figure as alternative text' => ['Otros', $xpath->evaluate('string(//img[@src="b.png"]/@alt)')],
	'footnote' => [
		'Uno <i>dos <b>tres</b></i> &amp; <a href="https://example.org/?a=1&amp;b=2">e</a><br/>Otro <span class="inline-formula jatsParser__formula"><span class="formula-tex">\(x&lt;2\)</span></span> <a id="x3" href="#bib1" data-ref-type="bibr" class="citation-link">1</a>',
		$note,
	],
] as $name => [$expected, $actual]) {
	echo ($expected === $actual ? 'ok   ' : 'FAIL ') . $name . "\n";
	if ($expected !== $actual) {
		$failed++;
		echo "  expected: $expected\n  actual:   $actual\n";
	}
}
exit($failed ? 1 : 0);
