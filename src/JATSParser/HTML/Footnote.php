<?php namespace JATSParser\HTML;

/**
 * HTML of the content of a JATS <fn>
 */
class Footnote {

	private const ELEMENTS = [
		'italic' => 'i', 'bold' => 'b', 'sup' => 'sup', 'sub' => 'sub', 'underline' => 'u', 'strike' => 's', 'monospace' => 'code',
	];

	public static function getContent(\DOMElement $footnote): string {
		$document = new \DOMDocument('1.0', 'utf-8');
		$paragraphs = [];
		foreach ((new \DOMXPath($footnote->ownerDocument))->query('.//p', $footnote) as $p) {
			$container = $document->createElement('span');
			self::appendChildren($container, $p);
			$html = '';
			foreach ($container->childNodes as $child) $html .= $document->saveXML($child);
			if (trim($html) !== '') $paragraphs[] = trim($html);
		}
		return implode('<br/>', $paragraphs);
	}

	private static function appendChildren(\DOMElement $target, \DOMNode $source): void {
		$document = $target->ownerDocument;
		foreach ($source->childNodes as $child) {
			if ($child instanceof \DOMText) {
				$target->appendChild($document->createTextNode($child->nodeValue));
				continue;
			}
			if (!$child instanceof \DOMElement) continue;

			if (isset(self::ELEMENTS[$child->nodeName])) {
				self::appendChildren($target->appendChild($document->createElement(self::ELEMENTS[$child->nodeName])), $child);
			} elseif ($child->nodeName === 'xref') {
				$link = $target->appendChild($document->createElement('a'));
				$link->setAttribute('id', $child->getAttribute('id'));
				$link->setAttribute('href', '#' . $child->getAttribute('rid'));
				$link->setAttribute('data-ref-type', $child->getAttribute('ref-type'));
				$link->setAttribute('class', 'citation-link');
				$link->appendChild($document->createTextNode($child->textContent));
			} elseif ($child->nodeName === 'ext-link') {
				$link = $target->appendChild($document->createElement('a'));
				$link->setAttribute('href', $child->getAttribute('xlink:href') ?: $child->getAttributeNS('http://www.w3.org/1999/xlink', 'href'));
				self::appendChildren($link, $child);
			} elseif ($child->nodeName === 'inline-formula' || $child->nodeName === 'disp-formula') {
				$xpath = new \DOMXPath($child->ownerDocument);
				$tex = $xpath->query('.//tex-math', $child)->item(0);
				$math = $xpath->query('.//*[local-name()="math"]', $child)->item(0);
				$target->appendChild(Formula::createInline($document, [
					'tex' => $tex ? trim($tex->textContent) : null,
					'mathml' => $math ? $child->ownerDocument->saveXML($math) : null,
				], trim($child->textContent)));
			} else {
				self::appendChildren($target, $child);
			}
		}
	}
}
