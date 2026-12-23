<?php namespace JATSParser\HTML;

use JATSParser\Body\DispFormula as JATSDispFormula;

/**
 * HTML markup of formulas.
 *
 * TeX is written between MathJax/KaTeX delimiters, \( … \) inline and \[ … \] for display formulas, inside an
 * element with the class "formula-tex"; MathML (used only when there is no TeX) is kept as a <math> element in the
 * MathML namespace, which browsers render natively. Every formula is wrapped in an element with the class
 * "jatsParser__formula", so the article page can typeset only those elements.
 *
 * Formats that can not typeset TeX (PDF, EPUB) call prepareForPrint() to remove the delimiters and show the TeX
 * source as is.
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
	 * For formats without a TeX renderer (PDF, EPUB): show the TeX source without the \( \) / \[ \] delimiters.
	 * MathML is replaced by its text unless $keepMathml (EPUB 3 supports MathML); kept MathML gets its namespace
	 * declaration, needed in XHTML.
	 *
	 * @return bool whether MathML was kept
	 */
	public static function prepareForPrint(\DOMDocument $dom, bool $keepMathml = false): bool {
		$xpath = new \DOMXPath($dom);
		foreach ($xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " formula-tex ")]') as $texNode) {
			$tex = $texNode->textContent;
			if (preg_match('/^\s*\\\\[\(\[](.*)\\\\[\)\]]\s*$/s', $tex, $matches)) {
				$tex = trim($matches[1]);
			}
			while ($texNode->firstChild) {
				$texNode->removeChild($texNode->firstChild);
			}
			$texNode->appendChild($dom->createTextNode($tex));
		}

		$keptMathml = false;
		$mathNodes = iterator_to_array($xpath->query('//*[local-name()="math"]'));
		foreach ($mathNodes as $math) {
			/* @var $math \DOMElement */
			if ($keepMathml) {
				if (!$math->namespaceURI) {
					$math->setAttribute('xmlns', JATSDispFormula::MATHML_NS);
				}
				$keptMathml = true;
				continue;
			}
			$span = $dom->createElement('span');
			$span->setAttribute('class', 'formula-text');
			$span->appendChild($dom->createTextNode(self::mathmlToText($math)));
			$math->parentNode->replaceChild($span, $math);
		}

		return $keptMathml;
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
