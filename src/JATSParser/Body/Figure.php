<?php namespace JATSParser\Body;

use JATSParser\Body\Document as Document;

class Figure extends AbstractElement {

	/* @var $label string */
	private $label;

	/* @var $link string */
	private $link;

	/* @var $altText string */
	private $altText;

	/* @var $id string */
	private $id;

	/* @var $content array; figure caption */
	private $content;

	/* @var $title array */
	private $title;

	public function __construct(\DOMElement $figureElement) {
		parent::__construct($figureElement);

		$this->id = $this->extractFromElement( "./@id", $figureElement);
	
		$this->label = "";
		/* 
		$this->label = $this->extractFromElement(".//label", $figureElement);
		$figureNumber = $this->getFigureNumber(); 
		$this->label = __('plugins.generic.jatsParser.figure.title') . ' ' . $figureNumber; // Translate the label if needed (e.g., "Figure 1" for english or "Figura 1" for spanish)
		*/

		$this->link = $this->extractFromElement(".//graphic/@xlink:href", $figureElement);
		$this->altText = trim((string) $this->extractFromElement(".//graphic/alt-text | ./alt-text", $figureElement));
		$this->title = $this->extractTitleOrCaption($figureElement, self::JATS_EXTRACT_TITLE);
		$this->content = $this->extractTitleOrCaption($figureElement, self::JATS_EXTRACT_CAPTION);

	}

	public function getContent(): ?array {
		return $this->content;
	}

	public function getLink(): ?string {
		return $this->link;
	}

	/** Alternative text; the title of the figure if it has none */
	public function getAltText(): string {
		if ($this->altText !== '') return $this->altText;
		$title = '';
		foreach ($this->title ?? [] as $text) $title .= $text->getContent();
		return trim($title);
	}

	public function getId(): ?string {
		return $this->id;
	}

	public function getTitle(): ?array {
		return $this->title;
	}

	public function getLabel(): ?string {
		return $this->label;
	}

	public function getFigureNumber(): ?string {
    if ($this->label) {
        // Extract one or more digits from the label string
        if (preg_match('/\d+/', $this->label, $matches)) {
            return $matches[0];
        }
    }
    return null;
}
}
