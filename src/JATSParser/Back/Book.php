<?php namespace JATSParser\Back;

use JATSParser\Back\AbstractReference as AbstractReference;

class Book extends AbstractReference {

	/* @var $title string */
	private $title;

	/* @var $publisherLoc string */
	private $publisherLoc;

	/* @var $publisherName string */
	private $publisherName;

	/* @var $volume string */
	private $volume;

	/* @var $edition string */
	private $edition;

	/* @var $comment string */
	private $comment;

	/* @var $fpage string */
	private $fpage;

	/* @var $lpage string */
	private $lpage;

	/* @var $pageRange string */
	private $pageRange;

	/* @var $accessDate string */
	private $accessDate;

	public function __construct(\DOMElement $reference) {

		parent::__construct($reference);

		$this->title = $this->extractFromElement($reference, ".//source[1]");
		$this->publisherLoc = $this->extractFromElement($reference, ".//publisher-loc[1]");
		$this->publisherName = $this->extractFromElement($reference, ".//publisher-name[1]");
		$this->url = $this->extractFromElement($reference, './/ext-link[1]|.//ext-link[@ext-link-type="uri"][1]|.//elocation-id[1]|.//uri[1]');
		$this->volume = $this->extractFromElement($reference, ".//volume[1]");
		$this->edition = $this->extractFromElement($reference, ".//edition[1]");
		$this->fpage = $this->extractFromElement($reference, ".//fpage[1]");
		$this->lpage = $this->extractFromElement($reference, ".//lpage[1]");
		$this->pageRange = $this->extractFromElement($reference, ".//page-range[1]");
		$isoAccessDate = $this->extractFromElement($reference, ".//date-in-citation[1]/@iso-8601-date");
		$this->accessDate = !empty($isoAccessDate) ? $isoAccessDate : $this->extractFromElement($reference, ".//date-in-citation[1]");
		$this->comment = $this->extractFromElement($reference, ".//comment[1]");
	}

	/**
	 * @return string
	 */
	public function getId(): string
	{
		return $this->id;
	}

	/**
	 * @return string
	 */
	public function getTitle(): string {
		return $this->title;
	}

	/**
	 * @return array
	 */
	public function getAuthors(): array
	{
		return $this->authors;
	}


	/**
	 * @return array
	 */
	public function getEditors(): array
	{
		return $this->editors;
	}

	/**
	 * @return string
	 */
	public function getYear(): string
	{
		return $this->year;
	}

	/**
	 * @return string
	 */
	public function getUrl(): string
	{
		return $this->url;
	}

	/**
	 * @return string
	 */
	public function getPublisherLoc(): string
	{
		return $this->publisherLoc;
	}

	/**
	 * @return string
	 */
	public function getPublisherName(): string
	{
		return $this->publisherName;
	}

	/**
	 * @return array
	 */
	public function getPubIdType(): array
	{
		return $this->pubIdType;
	}

	/**
	 * @return string
	 */
	public function getVolume(): string
	{
		return $this->volume;
	}

	/**
	 * @return string
	 */
	public function getEdition(): string
	{
		return $this->edition;
	}

	/**
	 * Extracts the year from the comment text if present (e.g. "(Original work published 1900)")
	 * @return string
	 */
	public function getComment(): string
	{
		if (preg_match('/\b(1[0-9]{3}|2[0-9]{3})\b/', $this->comment, $matches)) {
			return $matches[1];
		}
		return "";
	}

	public function getFpage(): string { return $this->fpage; }
	public function getLpage(): string { return $this->lpage; }

	public function getPages(): string
	{
		if (!empty($this->pageRange)) {
			return $this->pageRange;
		}
		if (!empty($this->fpage) && !empty($this->lpage)) {
			return ($this->fpage === $this->lpage) ? $this->fpage : $this->fpage . '-' . $this->lpage;
		}
		if (!empty($this->fpage)) {
			return $this->fpage;
		}
		return '';
	}

	public function getAccessDate(): string { return $this->accessDate; }
}
