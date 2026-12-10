<?php namespace JATSParser\Back;


use JATSParser\Back\AbstractReference as AbstractReference;

class Conference extends AbstractReference {

	/* @var $title string */
	private $title;

	/* @var $confName string */
	private $confName;

	/* @var $confLoc string */
	private $confLoc;

	/* @var $confDate string */
	private $confDate;

	/* @var $source string */
	private $source;

	/* @var $month string */
	private $month;

	/* @var $day string */
	private $day;

	/* @var $comment string */
	private $comment;

	/* @var $fpage string */
	private $fpage;

	/* @var $lpage string */
	private $lpage;

	/* @var $pageRange string */
	private $pageRange;

	/* @var $volume string */
	private $volume;

	/* @var $issue string */
	private $issue;

	/* @var $edition string */
	private $edition;

	/* @var $publisherName string */
	private $publisherName;

	/* @var $accessDate string */
	private $accessDate;

	public function __construct(\DOMElement $reference) {

		parent::__construct($reference);

		$this->title = $this->extractFromElement($reference, ".//article-title");
		$this->source = $this->extractFromElement($reference, ".//source");
		$this->confName = $this->extractFromElement($reference, ".//conf-name");
		$this->confLoc = $this->extractFromElement($reference, ".//conf-loc");
		$this->confDate = $this->extractFromElement($reference, ".//conf-date");
		$this->month = $this->extractFromElement($reference, ".//month[1]");
		$this->day = $this->extractFromElement($reference, ".//day[1]");
		$this->fpage = $this->extractFromElement($reference, ".//fpage[1]");
		$this->lpage = $this->extractFromElement($reference, ".//lpage[1]");
		$this->pageRange = $this->extractFromElement($reference, ".//page-range[1]");
		$this->volume = $this->extractFromElement($reference, ".//volume[1]");
		$this->issue = $this->extractFromElement($reference, ".//issue[1]");
		$this->edition = $this->extractFromElement($reference, ".//edition[1]");
		$this->publisherName = $this->extractFromElement($reference, ".//publisher-name[1]");
		$isoAccessDate = $this->extractFromElement($reference, ".//date-in-citation[1]/@iso-8601-date");
		$this->accessDate = !empty($isoAccessDate) ? $isoAccessDate : $this->extractFromElement($reference, ".//date-in-citation[1]");
		$this->url = $this->extractFromElement($reference, './/elocation-id[1]|.//ext-link[@ext-link-type="uri"][1]|.//uri[1]');
		$this->comment = $this->extractFromElement($reference, ".//comment[@content-type='presentation-type'][1]|.//comment[1]");
	}

	/**
	 * @return string
	 */
	public function getId()
	{
		return $this->id;
	}

	/**
	 * @return string
	 */
	public function getTitle(): string
	{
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
	public function getConfDate(): string
	{
		return $this->confDate;
	}

	/**
	 * @return string
	 */
	public function getConfLoc(): string
	{
		return $this->confLoc;
	}

	/**
	 * @return string
	 */
	public function getConfName(): string
	{
		return $this->confName;
	}

	/**
	 * @return string
	 */
	public function getSource(): string
	{
		return $this->source;
	}

	/**
	 * @return array
	 */
	public function getPubIdType(): array
	{
		return $this->pubIdType;
	}

	public function getMonth(): string { return $this->month; }
	public function getDay(): string { return $this->day; }

	// YYYY[-MM[-DD]]
	public function getIssuedDate(): string
	{
		$parts = array_values(array_filter([$this->year, $this->month, $this->day], static function($v) {
			return $v !== null && $v !== '';
		}));
		return implode('-', $parts);
	}

	public function getComment(): string
	{
		return $this->comment;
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

	public function getVolume(): string { return $this->volume; }
	public function getIssue(): string { return $this->issue; }
	public function getEdition(): string { return $this->edition; }
	public function getPublisherName(): string { return $this->publisherName; }
	public function getAccessDate(): string { return $this->accessDate; }
}

