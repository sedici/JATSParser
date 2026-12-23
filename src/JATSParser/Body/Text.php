<?php namespace JATSParser\Body;

use JATSParser\Body\JATSElement as JATSElement;
use JATSParser\Body\Document as Document;

class Text implements JATSElement {

	/* @var array
	 * defines the type of a paragraph content, possible options are:
	 * normal
	 * bold
	 * xref -> 2 dimensional array where key is actual xref element's attribute and value - it's value
	 * sup
	 * sub
	 */

	private $type;

	private $content;

	/* attributes of a prepared <inline-formula> (see Document::prepareInlineFormulas()) */
	public const FORMULA_TEX_ATTRIBUTE = 'data-jatsparser-tex';
	public const FORMULA_MATHML_ATTRIBUTE = 'data-jatsparser-mathml';

	/* @var array|null ['tex' => ?string, 'mathml' => ?string] if this text run is an inline formula */
	private $formula = null;

	private static $nodeCheck = array("bold", "italic", "sup", "sub", "xref", "underline", "monospace", "strike", "ext-link");

	public function __construct(\DOMText $paragraphContent) {
		$this->content = $paragraphContent->textContent;
		$parentNode = $paragraphContent->parentNode;
		if ($parentNode instanceof \DOMElement && $parentNode->nodeName === 'inline-formula' &&
			($parentNode->hasAttribute(self::FORMULA_TEX_ATTRIBUTE) || $parentNode->hasAttribute(self::FORMULA_MATHML_ATTRIBUTE))) {
			$this->formula = [
				'tex' => $parentNode->hasAttribute(self::FORMULA_TEX_ATTRIBUTE) ? $parentNode->getAttribute(self::FORMULA_TEX_ATTRIBUTE) : null,
				'mathml' => $parentNode->hasAttribute(self::FORMULA_MATHML_ATTRIBUTE) ? $parentNode->getAttribute(self::FORMULA_MATHML_ATTRIBUTE) : null,
			];
		}
		$this->extractTextNodeModifiers($paragraphContent);
		/* assign normal as a value to a text run if it has non */
		if ($this->type === NULL) {
			$this->type[] = "normal";
		}
	}

	/**
	 * @return string
	 */

	public function getContent() : string {
		return $this->content;
	}

	/**
	 * @return array|null ['tex' => ?string, 'mathml' => ?string] if this text run is an inline formula
	 */
	public function getFormula(): ?array {
		return $this->formula;
	}

	/**
	 * @return string[]
	 */
	public function getType(): array {
		return $this->type;
	}

	/**
	 * @return string[]
	 */
	public static function getNodeCheck(): array {
		return self::$nodeCheck;
	}

	/**
	 * @param \DOMText \DOMElement
	 */
	private function extractTextNodeModifiers($paragraphContent) {
		/* @var $parentNode \DOMElement */
		$parentNode = $paragraphContent->parentNode;
		if (in_array($parentNode->nodeName, self::$nodeCheck)) {
			$this->extractTextNodeModifiers($parentNode);
			if ($parentNode->nodeName === 'xref' || $parentNode->nodeName === 'ext-link') {
				$attributes = Document::getXpath()->query('@*', $parentNode);
				/* Need to rewrite DOMNodeList to a simple associative array */
				$xrefAttributes = array();
				foreach ($attributes as $attribute => $value) {
					$xrefAttributes[$value->nodeName] = $value->nodeValue;
				}
				$this->type[][$parentNode->nodeName] = $xrefAttributes;
			} else {
				$this->type[] = $parentNode->nodeName;
			}
		}
	}
}
