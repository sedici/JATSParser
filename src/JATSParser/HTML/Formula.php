<?php namespace JATSParser\HTML;

use JATSParser\Body\DispFormula as JATSDispFormula;
use JATSParser\Math\MathmlToSvg;
use JATSParser\Math\TexToMathml;

/**
 * HTML markup of formulas.
 *
 * TeX is written between MathJax/KaTeX delimiters, \( … \) inline and \[ … \] for display formulas, inside an
 * element with the class "formula-tex"; MathML (used only when there is no TeX) is kept as a <math> element in the
 * MathML namespace, which browsers render natively. Every formula is wrapped in an element with the class
 * "jatsParser__formula", so the article page can typeset only those elements.
 *
 * Formats that can not typeset TeX call prepareForPrint(): MathML for EPUB, vector images for PDF.
 */
class Formula {

	public const WRAPPER_CLASS = 'jatsParser__formula';

	public static function createDisplay(\DOMDocument $document, JATSDispFormula $formula): \DOMElement {
		$wrapper = $document->createElement('div');
		$wrapper->setAttribute('class', 'disp-formula ' . self::WRAPPER_CLASS);
		if ($formula->getId()) {
			$wrapper->setAttribute('id', $formula->getId());
		}
		$wrapper->appendChild(self::createContent($document, $formula->getTex(), $formula->getMathml(), $formula->getContent(), true));
		if ($formula->getLabel() !== null) {
			$label = $document->createElement('span');
			$label->setAttribute('class', 'formula-label');
			$label->appendChild($document->createTextNode($formula->getLabel()));
			$wrapper->appendChild($label);
		}
		return $wrapper;
	}

	/**
	 * @param array $formula ['tex' => ?string, 'mathml' => ?string], see \JATSParser\Body\Text::getFormula()
	 */
	public static function createInline(\DOMDocument $document, array $formula, string $fallbackText): \DOMElement {
		$wrapper = $document->createElement('span');
		$wrapper->setAttribute('class', 'inline-formula ' . self::WRAPPER_CLASS);
		$wrapper->appendChild(self::createContent($document, $formula['tex'] ?? null, $formula['mathml'] ?? null, $fallbackText, false));
		return $wrapper;
	}

	private static function createContent(\DOMDocument $document, ?string $tex, ?string $mathml, string $fallbackText, bool $display): \DOMNode {
		if ($tex !== null && $tex !== '') {
			$span = $document->createElement('span');
			$span->setAttribute('class', 'formula-tex');
			$span->appendChild($document->createTextNode($display ? '\\[' . $tex . '\\]' : '\\(' . $tex . '\\)'));
			return $span;
		}

		if ($mathml !== null && $mathml !== '') {
			$mathDocument = new \DOMDocument();
			if (@$mathDocument->loadXML($mathml) && $mathDocument->documentElement) {
				$math = self::copyWithoutNamespace($document, $mathDocument->documentElement);
				if ($display) {
					$math->setAttribute('display', 'block');
				}
				return $math;
			}
		}

		$span = $document->createElement('span');
		$span->setAttribute('class', 'formula-text');
		$span->appendChild($document->createTextNode($fallbackText));
		return $span;
	}

	/**
	 * MathML elements are written without namespace: the HTML is serialized as XML and loaded again as HTML,
	 * where a <math> element is MathML by its name (a namespace would add prefixes)
	 */
	private static function copyWithoutNamespace(\DOMDocument $document, \DOMNode $node): ?\DOMNode {
		if ($node instanceof \DOMElement) {
			$element = $document->createElement($node->localName);
			foreach ($node->attributes as $attr) {
				$element->setAttribute($attr->localName, $attr->value);
			}
			foreach ($node->childNodes as $child) {
				$copy = self::copyWithoutNamespace($document, $child);
				if ($copy) $element->appendChild($copy);
			}
			return $element;
		}
		if ($node instanceof \DOMText) {
			return $document->createTextNode($node->textContent);
		}
		return null;
	}

	/**
	 * For formats without a TeX renderer. In EPUB the formulas are MathML, also those written in TeX; in PDF they are
	 * vector images, drawn with the outlines of the font $fontPath.
	 *
	 * If the TeX has something that can not be translated, its source is shown, without the \( \) / \[ \] delimiters;
	 * a MathML that can not be drawn is shown as linear text.
	 *
	 * @param string|null $fontPath font of the formulas for PDF; null to keep the MathML (EPUB)
	 */
	public static function prepareForPrint(\DOMDocument $dom, ?string $fontPath = null): void {
		$xpath = new \DOMXPath($dom);
		foreach (iterator_to_array($xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " formula-tex ")]')) as $texNode) {
			$tex = $texNode->textContent;
			$display = false;
			if (preg_match('/^\s*\\\\([\(\[])(.*)\\\\[\)\]]\s*$/s', $tex, $matches)) {
				$display = $matches[1] === '[';
				$tex = trim($matches[2]);
			}
			$mathml = TexToMathml::convert($tex, $display);
			$formula = null;
			if ($mathml !== null) $formula = $fontPath ? self::createImage($dom, $mathml, $tex, $fontPath) : self::importMathml($dom, $mathml);
			if ($formula) {
				$texNode->parentNode->replaceChild($formula, $texNode);
				continue;
			}
			while ($texNode->firstChild) {
				$texNode->removeChild($texNode->firstChild);
			}
			$texNode->appendChild($dom->createTextNode($tex));
		}

		foreach (iterator_to_array($xpath->query('//*[local-name()="math"]')) as $math) {
			/* @var $math \DOMElement */
			if (!$fontPath) {
				// Namespace declaration, needed in XHTML
				if (!$math->namespaceURI && !$math->hasAttribute('xmlns')) {
					$math->setAttribute('xmlns', JATSDispFormula::MATHML_NS);
				}
				continue;
			}
			$text = self::mathmlToText($math);
			$image = self::createImage($dom, $dom->saveXML($math), $text, $fontPath);
			if (!$image) {
				$image = $dom->createElement('span');
				$image->setAttribute('class', 'formula-text');
				$image->appendChild($dom->createTextNode($text));
			}
			$math->parentNode->replaceChild($image, $math);
		}

		if ($fontPath) {
			self::alignLabels($dom, $xpath);
			// Destination of the cross-references to the formula: mPDF needs a named anchor
			foreach (iterator_to_array($xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " disp-formula ")][@id]')) as $wrapper) {
				$anchor = $dom->createElement('a');
				$anchor->setAttribute('name', $wrapper->getAttribute('id'));
				$wrapper->parentNode->insertBefore($anchor, $wrapper);
			}
		}
	}

	private static function importMathml(\DOMDocument $dom, string $mathml): ?\DOMNode {
		$document = new \DOMDocument();
		return @$document->loadXML($mathml) ? self::copyWithoutNamespace($dom, $document->documentElement) : null;
	}

	/**
	 * Image of a formula with the size of the text around it (em)
	 */
	private static function createImage(\DOMDocument $dom, string $mathml, string $alternativeText, string $fontPath): ?\DOMElement {
		$drawing = MathmlToSvg::convert($mathml, $fontPath);
		if (!$drawing) return null;
		$image = $dom->createElement('img');
		$image->setAttribute('src', 'data:image/svg+xml;base64,' . base64_encode($drawing['svg']));
		$image->setAttribute('alt', $alternativeText);
		$image->setAttribute('class', 'formula-image');
		$image->setAttribute('style', sprintf('width: %.3Fem; height: %.3Fem; vertical-align: middle; margin: 0;', $drawing['width'], $drawing['height']));
		return $image;
	}

	/**
	 * mPDF has no flexible boxes: a numbered formula is a table, with the formula centered and the number at the right
	 */
	private static function alignLabels(\DOMDocument $dom, \DOMXPath $xpath): void {
		foreach (iterator_to_array($xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " disp-formula ")][span[@class="formula-label"]]')) as $wrapper) {
			$label = $xpath->query('span[@class="formula-label"]', $wrapper)->item(0);
			$table = $dom->createElement('table');
			$table->setAttribute('class', 'formula-table');
			$table->setAttribute('width', '100%');
			$row = $table->appendChild($dom->createElement('tr'));
			$row->appendChild(self::createCell($dom, '10%', 'left'));
			$content = $row->appendChild(self::createCell($dom, '80%', 'center'));
			$number = $row->appendChild(self::createCell($dom, '10%', 'right'));
			$number->appendChild($label);
			while ($wrapper->firstChild) $content->appendChild($wrapper->firstChild);
			$wrapper->appendChild($table);
		}
	}

	private static function createCell(\DOMDocument $dom, string $width, string $align): \DOMElement {
		$cell = $dom->createElement('td');
		$cell->setAttribute('width', $width);
		$cell->setAttribute('style', "text-align: $align; vertical-align: middle; border: none; padding: 0;");
		return $cell;
	}

	/**
	 * Linear text of a MathML element, readable without a renderer: a/b for fractions, x^2, x_i, √(x)
	 */
	public static function mathmlToText(\DOMNode $node): string {
		if ($node instanceof \DOMText) {
			return trim(preg_replace('/\s+/u', ' ', $node->textContent));
		}
		if (!($node instanceof \DOMElement)) return '';

		$children = [];
		foreach ($node->childNodes as $child) {
			if ($child instanceof \DOMElement) $children[] = $child;
		}
		$part = function (int $i) use ($children): string {
			if (!isset($children[$i])) return '';
			$text = self::mathmlToText($children[$i]);
			// group anything longer than a single token
			return (mb_strlen($text) > 1 && !preg_match('/^[\w.]+$/u', $text)) ? '(' . $text . ')' : $text;
		};

		switch ($node->localName) {
			case 'annotation':
			case 'annotation-xml':
				return '';
			case 'semantics':
				return isset($children[0]) ? self::mathmlToText($children[0]) : '';
			case 'mfrac':
				return $part(0) . '/' . $part(1);
			case 'msup':
				return $part(0) . '^' . $part(1);
			case 'msub':
				return $part(0) . '_' . $part(1);
			case 'msubsup':
			case 'munderover':
				return $part(0) . '_' . $part(1) . '^' . $part(2);
			case 'munder':
				return $part(0) . '_' . $part(1);
			case 'mover':
				return $part(0) . '^' . $part(1);
			case 'msqrt':
				$inner = '';
				foreach ($children as $child) $inner .= self::mathmlToText($child);
				return '√(' . $inner . ')';
			case 'mroot':
				return $part(1) . '√(' . self::mathmlToText($children[0] ?? $node) . ')';
			case 'mo':
				$operator = trim($node->textContent);
				return in_array($operator, ['(', ')', '[', ']', '{', '}', ',', '|'], true) ? $operator : ' ' . $operator . ' ';
			default:
				if (empty($children)) {
					return trim(preg_replace('/\s+/u', ' ', $node->textContent));
				}
				$text = '';
				foreach ($children as $child) $text .= self::mathmlToText($child);
				return $node->localName === 'math' ? trim(preg_replace('/ {2,}/', ' ', $text)) : $text;
		}
	}
}
