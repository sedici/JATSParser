<?php namespace JATSParser\Body;

use JATSParser\Body\Section as Section;
use JATSParser\Back\Journal as Journal;
use JATSParser\Back\Book as Book;
use JATSParser\Back\Chapter as Chapter;
use JATSParser\Back\Conference as Conference;
use JATSParser\Back\Webpage as Webpage;
use JATSParser\Back\Thesis as Thesis;
use JATSParser\Back\Magazine as Magazine;
use JATSParser\Back\Dataset as Dataset;
use JATSParser\Back\Software as Software;
use JATSParser\Back\Patent as Patent;
use JATSParser\Back\Article as Article;
use JATSParser\Back\Newspaper as Newspaper;

class Document {

	/* @var $document \DOMDocument */
	private $document;

	/* @var $xpath \DOMXPath */
	private static $xpath;

	/* @var $documentPath \String */
	private $documentPath;

	/* var $articleSections array */
	private $articleContent = array();

	/* var $references array of article's References */
	private $references = array();


	function __construct(?string $documentPath) {
		$document = new \DOMDocument;
		$this->document = $document->load($documentPath);
		self::$xpath = new \DOMXPath($document);
		self::prepareInlineFormulas($document);

		$this->extractContent();
		$this->extractReferences();
	}

	public static function getXpath() : \DOMXPath {
		return self::$xpath;
	}

	public function getDocumentPath () : string {
		return $this->documentPath;
	}

	public function getArticleSections() : array {
		return $this->articleContent;
	}

	public function getReferences() : array {
		return $this->references;
	}

	/* @brief Constructor for references
	 * JATS XML can give us a little, if not at all, information about reference type;
	 * Here we are trying to determine the type of citation by element-citation node attribute or names of nodes which reference contains;
	 * Supported types are: journal, book, chapter, conference, webpage, and thesis.
	 */
	private function extractReferences() {
		$references = array();
		foreach(self::$xpath->evaluate("/article/back/ref-list/ref") as $reference ) {
			/* @var $reference \DOMElement */
			$citationTypeNodes = self::$xpath->query(".//element-citation[1]/@publication-type|.//mixed-citation[1]/@publication-type|.//citation-alternatives[1]/@publication-type", $reference );
			if ($citationTypeNodes->length > 0) {
				foreach ($citationTypeNodes as $citationTypeNode) {
					/* @var $citationTypeNode \DOMAttr */
					switch ($citationTypeNode->nodeValue) {
						case "journal":
							$journal = new Journal($reference);
							$references[] = $journal;
							break;
						case "article":
							$art = new Article($reference);
							$references[] = $art;
							break;
						case "book":
							$book = new Book($reference);
							$references[] = $book;
							break;
						case "chapter":
							$chapter = new Chapter($reference);
							$references[] = $chapter;
							break;
						case "confproc": // Add this
						case "conference":
							$conference = new Conference($reference);
							$references[] = $conference;
							break;
						case "webpage":
							$web = new Webpage($reference);
							$references[] = $web;
							break;
						case "thesis":
							$thesis = new Thesis($reference);
							$references[] = $thesis;
							break;
						case "magazine":               
						case "article-magazine":       
							$mag = new Magazine($reference);
							$references[] = $mag;
							break;
						case "data":           
						case "dataset":           
							$data = new Dataset($reference);
							$references[] = $data;
							break;
						case "software":
							$soft = new Software($reference);
							$references[] = $soft;
							break;
						case "newspaper":
							$news = new Newspaper($reference);
							$references[] = $news;
							break;
						case "patent":
							$pat = new Patent($reference);
							$references[] = $pat;
							break;
						default:
							$defaultRef = new Journal($reference);
							$references[] = $defaultRef;
							break;
					}
				}
			} else {
				$chapterTitleNode = self::$xpath->query(".//chapter-title", $reference);
				if ($chapterTitleNode->length > 0) {
					$probablyChapter = new Chapter($reference);
					$references[] = $probablyChapter;
				} else {
					$publisherName = self::$xpath->query(".//publisher-name", $reference);
					if($publisherName->length > 0) {
						$probablyBook = new Book($reference);
						$references[] = $probablyBook;
					} else {
						$confNameNode = self::$xpath->query(".//conf-name", $reference);
						if($confNameNode->length > 0) {
							$probablyConference = new Conference($reference);
							$references[] = $probablyConference;
						} else {
							$probablyJournal = new Journal($reference);
							$references[] = $probablyJournal;
						}
					}
				}
			}
		}
		$this->references = $references;
	}

	/**
	 * Reduce every <inline-formula> to a single text node (its TeX source, or the text of its MathML), keeping the
	 * formula in attributes: text runs are collected with .//text() everywhere (paragraphs, list items, table
	 * cells, captions), so the formula then becomes one Text object instead of pieces of TeX or MathML
	 * (see Text::getFormula()).
	 */
	private static function prepareInlineFormulas(\DOMDocument $document): void {
		$formulas = iterator_to_array($document->getElementsByTagName('inline-formula'));
		foreach ($formulas as $formula) {
			/* @var $formula \DOMElement */
			$tex = DispFormula::extractTex($formula);
			$mathml = DispFormula::extractMathml($formula);
			$text = $tex ?? trim(preg_replace('/\s+/u', ' ', $formula->textContent));
			while ($formula->firstChild) {
				$formula->removeChild($formula->firstChild);
			}
			if ($tex !== null) $formula->setAttribute(Text::FORMULA_TEX_ATTRIBUTE, $tex);
			if ($mathml !== null) $formula->setAttribute(Text::FORMULA_MATHML_ATTRIBUTE, $mathml);
			$formula->appendChild($document->createTextNode($text));
		}
	}

	private function extractContent(): void
	{
		$articleContent = array();
		foreach (self::$xpath->evaluate("/article/body") as $body) {
			foreach (self::$xpath->evaluate(".//sec|./p|./list|./table-wrap|./fig|./media|./disp-quote|./verse-group|./disp-formula", $body) as $content) {
				switch ($content->nodeName) {
					case "sec":
						$articleSection = new Section($content);
						$articleContent[] = $articleSection;
						break;
					case "p":
						$par = new Par($content);
						$articleContent[] = $par;
						if (!empty($par->getBlockElements())) {
							foreach ($par->getBlockElements() as $blockElement) {
								$articleContent[] = $blockElement;
							}
						}
						break;
					case "list":
						$list = new Listing($content);
						$articleContent[] = $list;
						break;
					case "table-wrap":
						$table = new Table($content);
						$articleContent[] = $table;
						break;
					case "fig":
						$figure = new Figure($content);
						$articleContent[] = $figure;
						break;
					case "media":
						$media = new Media($content);
						$articleContent[] = $media;
						break;
					case "disp-quote":
						$dispQuote = new DispQuote($content);
						$articleContent[] = $dispQuote;
						break;
					case "verse-group":
						$verse = new Verse($content);
						$articleContent[] = $verse;
						break;
					case "disp-formula":
						$articleContent[] = new DispFormula($content);
						break;
				}
			}
		}
		$this->articleContent = $articleContent;
	}

}
