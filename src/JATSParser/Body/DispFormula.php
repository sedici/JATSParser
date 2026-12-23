<?php namespace JATSParser\Body;

/**
 * Display formula (<disp-formula>). The formula itself can be given as TeX (<tex-math>) and/or as MathML
 * (<mml:math>), directly or inside <alternatives>.
 */
class DispFormula extends AbstractElement {

	public const MATHML_NS = 'http://www.w3.org/1998/Math/MathML';

	/* @var $id string|null */
	private $id;

	/* @var $label string|null */
	private $label;

	/* @var $tex string|null TeX source, without math delimiters */
	private $tex;

	/* @var $mathml string|null serialized <math> element (MathML namespace) */
	private $mathml;

	public function __construct(\DOMElement $formulaElement) {
		parent::__construct($formulaElement);

		$this->id = $this->extractFromElement('./@id', $formulaElement);
		$label = $this->extractFromElement('./label', $formulaElement);
		$this->label = $label !== null && trim($label) !== '' ? trim($label) : null;
		$this->tex = self::extractTex($formulaElement);
		$this->mathml = self::extractMathml($formulaElement);
	}

	/**
	 * Formula content: the TeX source, or the text of the MathML if there is no TeX
	 */
	public function getContent(): string {
		if ($this->tex !== null) return $this->tex;
		if ($this->mathml !== null) {
			$doc = new \DOMDocument();
			if (@$doc->loadXML($this->mathml)) return trim(preg_replace('/\s+/u', ' ', $doc->textContent));
		}
		return '';
	}

	public function getId(): ?string {
		return $this->id;
	}

	public function getLabel(): ?string {
		return $this->label;
	}

	public function getTex(): ?string {
		return $this->tex;
	}

	public function getMathml(): ?string {
		return $this->mathml;
	}

	/**
	 * TeX source of a formula element: the first <tex-math>, without $…$, \(…\), \[…\] or a LaTeX document wrapper
	 */
	public static function extractTex(\DOMElement $formulaElement): ?string {
		foreach ($formulaElement->getElementsByTagName('tex-math') as $texMath) {
			$tex = self::stripDelimiters($texMath->textContent);
			if ($tex !== '') return $tex;
		}
		return null;
	}

	/**
	 * Serialized MathML of a formula element (the first <math> element in the MathML namespace, with any prefix)
	 */
	public static function extractMathml(\DOMElement $formulaElement): ?string {
		$mathNodes = $formulaElement->getElementsByTagNameNS(self::MATHML_NS, 'math');
		if ($mathNodes->length === 0) {
			// MathML without namespace declaration
			foreach ($formulaElement->getElementsByTagName('*') as $node) {
				if ($node->localName === 'math') {
					$mathNodes = [$node];
					break;
				}
			}
		}
		foreach ($mathNodes as $mathNode) {
			$doc = new \DOMDocument('1.0', 'utf-8');
			$doc->appendChild(self::copyAsMathml($doc, $mathNode));
			return $doc->saveXML($doc->documentElement);
		}
		return null;
	}

	/**
	 * Copy of a MathML subtree as unprefixed elements in the MathML namespace
	 */
	private static function copyAsMathml(\DOMDocument $doc, \DOMNode $node): ?\DOMNode {
		if ($node instanceof \DOMElement) {
			$element = $doc->createElementNS(self::MATHML_NS, $node->localName);
			foreach ($node->attributes as $attr) {
				if ($attr->namespaceURI !== null && $attr->namespaceURI !== self::MATHML_NS) continue;
				$element->setAttribute($attr->localName, $attr->value);
			}
			foreach ($node->childNodes as $child) {
				$copy = self::copyAsMathml($doc, $child);
				if ($copy) $element->appendChild($copy);
			}
			return $element;
		}
		if ($node instanceof \DOMText) {
			return $doc->createTextNode($node->textContent);
		}
		return null;
	}

	private static function stripDelimiters(string $tex): string {
		$tex = trim($tex);
		// A full LaTeX document: keep only the body
		if (preg_match('/\\\\begin\{document\}(.*)\\\\end\{document\}/s', $tex, $matches)) {
			$tex = trim($matches[1]);
		}
		$pairs = [['$$', '$$'], ['\\[', '\\]'], ['\\(', '\\)'], ['$', '$']];
		foreach ($pairs as [$open, $close]) {
			$length = strlen($open);
			if (strlen($tex) > 2 * $length && substr($tex, 0, $length) === $open && substr($tex, -strlen($close)) === $close) {
				return trim(substr($tex, $length, -strlen($close)));
			}
		}
		foreach (['equation*', 'equation', 'displaymath', 'math'] as $env) {
			$pattern = '/^\\\\begin\{' . preg_quote($env, '/') . '\}(.*)\\\\end\{' . preg_quote($env, '/') . '\}$/s';
			if (preg_match($pattern, $tex, $matches)) {
				return trim($matches[1]);
			}
		}
		return $tex;
	}
}
