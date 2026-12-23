<?php namespace JATSParser\Math;

/**
 * Draws presentation MathML as SVG with the outlines of the font, for the formats that can not typeset formulas (PDF).
 *
 * The rules of spacing and position are a simplified version of those of TeX (The TeXbook, appendix G). Sizes are in em.
 */
class MathmlToSvg {

	private const AXIS = 0.26;
	private const RULE = 0.045;
	private const SCRIPT_SCALES = [1, 0.7, 0.55];
	private const X_HEIGHT = 0.45;
	private const NAMESPACE = 'http://www.w3.org/1998/Math/MathML';
	/** SVG units per em */
	private const UNIT = 1000;

	/** Spaces between classes in 1/18 em; negative: only out of scripts (The TeXbook, chapter 18) */
	private const SPACES = [
		'ord' => ['op' => 3, 'bin' => -4, 'rel' => -5, 'inner' => -3],
		'op' => ['ord' => 3, 'op' => 3, 'rel' => -5, 'inner' => -3],
		'bin' => ['ord' => -4, 'op' => -4, 'open' => -4, 'inner' => -4],
		'rel' => ['ord' => -5, 'op' => -5, 'open' => -5, 'inner' => -5],
		'close' => ['op' => 3, 'bin' => -4, 'rel' => -5, 'inner' => -3],
		'punct' => ['ord' => -3, 'op' => -3, 'rel' => -3, 'open' => -3, 'close' => -3, 'punct' => -3, 'inner' => -3],
		'inner' => ['ord' => -3, 'op' => 3, 'bin' => -4, 'rel' => -5, 'open' => -3, 'punct' => -3, 'inner' => -3],
	];
	private const BINARY = '+−±∓×÷⋅·∗∘•⋆⊕⊖⊗⊙∪∩⊔⊓⊎∖∧∨≀⨿-*';
	private const RELATIONS = '=<>≤≥≪≫≠≈≅≃∼≡∝≐≺≻⪯⪰≲≳⩽⩾≍≜∈∉∋⊂⊃⊆⊇⊊⊈⊄∴∵⊥∥∣∤⊢⊣⊨→←↔⇒⇐⇔↦↑↓↕⟶⟵⟷⟹⟸⟺⇌⇄↪⇀↗↘:≮≯≰≱≢≁≉∦';
	private const LARGE = '∑∏∐⋃⋂⋁⋀⨁⨂⨀∫∬∭∮';
	private const INTEGRALS = '∫∬∭∮';
	private const PAIRS = ['(' => 'open', '[' => 'open', '{' => 'open', '⟨' => 'open', '⌈' => 'open', '⌊' => 'open', ')' => 'close', ']' => 'close', '}' => 'close', '⟩' => 'close', '⌉' => 'close', '⌋' => 'close'];
	/** Mathematical alphabets: first capital and small letter, and the letters that are in another place */
	private const ALPHABETS = [
		'italic' => [0x1D434, 0x1D44E, ['h' => 'ℎ']],
		'bold' => [0x1D400, 0x1D41A, []],
		'bold-italic' => [0x1D468, 0x1D482, []],
		'double-struck' => [0x1D538, 0x1D552, ['C' => 'ℂ', 'H' => 'ℍ', 'N' => 'ℕ', 'P' => 'ℙ', 'Q' => 'ℚ', 'R' => 'ℝ', 'Z' => 'ℤ']],
		'script' => [0x1D49C, 0x1D4B6, ['B' => 'ℬ', 'E' => 'ℰ', 'F' => 'ℱ', 'H' => 'ℋ', 'I' => 'ℐ', 'L' => 'ℒ', 'M' => 'ℳ', 'R' => 'ℛ', 'e' => 'ℯ', 'g' => 'ℊ', 'o' => 'ℴ']],
		'fraktur' => [0x1D504, 0x1D51E, ['C' => 'ℭ', 'H' => 'ℌ', 'I' => 'ℑ', 'R' => 'ℜ', 'Z' => 'ℨ']],
		'sans-serif' => [0x1D5A0, 0x1D5BA, []],
		'monospace' => [0x1D670, 0x1D68A, []],
	];
	private const DIGITS = ['bold' => 0x1D7CE, 'bold-italic' => 0x1D7CE, 'double-struck' => 0x1D7D8, 'sans-serif' => 0x1D7E2, 'monospace' => 0x1D7F6];
	private const GREEK = ['bold' => [0x1D6A8, 0x1D6C2], 'italic' => [0x1D6E2, 0x1D6FC], 'bold-italic' => [0x1D71C, 0x1D736]];
	private const GREEK_VARIANTS = ['∂' => 25, 'ϵ' => 26, 'ϑ' => 27, 'ϰ' => 28, 'ϕ' => 29, 'ϱ' => 30, 'ϖ' => 31];

	private $font;

	private function __construct(GlyphFont $font) {
		$this->font = $font;
	}

	/**
	 * @return array|null ['svg' => string, 'width' => em, 'height' => em, 'depth' => em]; height is the total one and
	 *   depth, the part below the baseline. null if there is something that can not be drawn
	 */
	public static function convert(string $mathml, string $fontPath): ?array {
		$document = new \DOMDocument();
		if (!@$document->loadXML($mathml) || !$document->documentElement) return null;
		try {
			$renderer = new self(GlyphFont::load($fontPath));
			$math = $document->documentElement;
			$box = $renderer->row(self::elements($math), 0, $math->getAttribute('display') === 'block');
		} catch (\RuntimeException $e) {
			return null;
		}
		if ($box->width <= 0) return null;

		// Italic letters may go a little out of their box
		$margin = 0.06;
		$width = $box->width + 2 * $margin;
		$height = $box->height + $box->depth + 2 * $margin;
		$paths = $box->toPaths(self::UNIT, $margin * self::UNIT, ($box->height + $margin) * self::UNIT);
		$svg = sprintf('<svg xmlns="http://www.w3.org/2000/svg" width="%1$d" height="%2$d" viewBox="0 0 %1$d %2$d">', ceil($width * self::UNIT), ceil($height * self::UNIT));
		foreach ($paths as $path) $svg .= '<path fill="#000000" stroke="none" d="' . $path . '"/>';
		return ['svg' => $svg . '</svg>', 'width' => $width, 'height' => $height, 'depth' => $box->depth + $margin];
	}

	/** @return \DOMElement[] */
	private static function elements(\DOMNode $node): array {
		return array_values(array_filter(iterator_to_array($node->childNodes), fn ($child) => $child instanceof \DOMElement));
	}

	private static function text(\DOMElement $node): string {
		return trim(preg_replace('/[ \t\r\n]+/', ' ', $node->textContent), " \t\r\n");
	}

	private function scale(int $level): float {
		return self::SCRIPT_SCALES[min($level, 2)];
	}

	private static function length(string $value, float $em, float $default): float {
		if (preg_match('/^\s*(-?[\d.]+)\s*(em|ex|px|pt|mu)?\s*$/', $value, $matches)) {
			$units = ['em' => 1, 'ex' => 0.45, 'px' => 0.0625, 'pt' => 0.083, 'mu' => 1 / 18, '' => 1];
			return $matches[1] * $units[$matches[2] ?? ''] * $em;
		}
		$names = ['thinmathspace' => 3, 'mediummathspace' => 4, 'thickmathspace' => 5];
		return isset($names[$value]) ? $names[$value] / 18 * $em : $default;
	}

	private function layout(\DOMElement $node, int $level, bool $display): Box {
		$children = self::elements($node);
		$child = function (int $i) use ($children): \DOMElement {
			if (!isset($children[$i])) throw new \RuntimeException('Missing element');
			return $children[$i];
		};
		switch ($node->localName) {
			case 'mi': return $this->identifier($node, $level);
			case 'mn': return $this->string(self::text($node), $node->getAttribute('mathvariant') ?: 'normal', $level);
			case 'mtext': return $this->string($node->textContent, $node->getAttribute('mathvariant') ?: 'normal', $level);
			case 'mo': return $this->operator($node, $level, $display);
			case 'mspace': return new Box(self::length($node->getAttribute('width'), $this->scale($level), 0));
			case 'semantics': return $children ? $this->layout($children[0], $level, $display) : new Box();
			case 'annotation': case 'annotation-xml': case 'none': case 'mprescripts': return new Box();
			case 'mstyle': case 'math': case 'mrow': case 'mpadded': case 'merror':
				if ($node->hasAttribute('displaystyle')) $display = $node->getAttribute('displaystyle') === 'true';
				if ($node->hasAttribute('scriptlevel')) $level = max(0, (int) $node->getAttribute('scriptlevel'));
				return $this->row($children, $level, $display);
			case 'mphantom': return $this->row($children, $level, $display)->clear();
			case 'mfrac': return $this->fraction($node, $child(0), $child(1), $level, $display);
			case 'msqrt': return $this->radical($this->row($children, $level, $display), null, $level);
			case 'mroot': return $this->radical($this->layout($child(0), $level, $display), $this->layout($child(1), 2, false), $level);
			case 'msub': return $this->scripts($child(0), $child(1), null, $level, $display);
			case 'msup': return $this->scripts($child(0), null, $child(1), $level, $display);
			case 'msubsup': return $this->scripts($child(0), $child(1), $child(2), $level, $display);
			case 'munder': return $this->limits($child(0), $child(1), null, $level, $display);
			case 'mover':
				$mark = $child(1);
				if ($node->getAttribute('accent') === 'true' || ($mark->localName === 'mo' && in_array(self::text($mark), ['ˆ', '^', '˜', '~', '¯', '‾', '˙', '¨', '´', '`', '˘', 'ˇ', '˚'], true))) return $this->accent($child(0), $mark, $level, $display);
				return $this->limits($child(0), null, $mark, $level, $display);
			case 'munderover': return $this->limits($child(0), $child(1), $child(2), $level, $display);
			case 'mmultiscripts': return $this->multiscripts($children, $level, $display);
			case 'mtable': return $this->table($node, $level, $display);
			case 'mfenced': return $this->mfenced($node, $children, $level, $display);
			case 'menclose': return $this->enclose($node, $this->row($children, $level, $display), $level);
			default: throw new \RuntimeException('Unknown element ' . $node->localName);
		}
	}

	// Characters

	private static function styled(string $char, string $variant): string {
		if ($variant === 'normal' || $variant === '') return $char;
		$code = mb_ord($char, 'UTF-8');
		$bold = strpos($variant, 'bold') !== false;
		if ($code >= 0x30 && $code <= 0x39) return isset(self::DIGITS[$variant]) ? mb_chr(self::DIGITS[$variant] + $code - 0x30, 'UTF-8') : $char;
		if (isset(self::ALPHABETS[$variant]) && preg_match('/^[A-Za-z]$/', $char)) {
			[$capital, $small, $exceptions] = self::ALPHABETS[$variant];
			return $exceptions[$char] ?? mb_chr($code >= 0x61 ? $small + $code - 0x61 : $capital + $code - 0x41, 'UTF-8');
		}
		if (isset(self::GREEK[$variant])) {
			[$capital, $small] = self::GREEK[$variant];
			if ($code >= 0x391 && $code <= 0x3A9) return mb_chr($capital + $code - 0x391, 'UTF-8');
			if ($code >= 0x3B1 && $code <= 0x3C9) return mb_chr($small + $code - 0x3B1, 'UTF-8');
			if (isset(self::GREEK_VARIANTS[$char])) return mb_chr($small + self::GREEK_VARIANTS[$char], 'UTF-8');
		}
		return $char;
	}

	private function glyph(string $char, string $variant = 'normal'): array {
		if ($char === 'ρ' && $variant === 'italic') {
			// The italic rho of FreeSerif has the shape of the variant (ϱ): the upright one, slanted
			$glyph = $this->font->glyph($char);
			if (!$glyph) throw new \RuntimeException("Character $char is not in the font");
			foreach ($glyph['path'] as $i => $step) {
				for ($j = 1; $j < count($step); $j += 2) $glyph['path'][$i][$j] += 0.2 * $step[$j + 1];
			}
			$glyph['box'][0] += 0.2 * $glyph['box'][1];
			$glyph['box'][2] += 0.1 * $glyph['box'][3];
			return $glyph;
		}
		$glyph = $this->font->glyph(self::styled($char, $variant)) ?? $this->font->glyph($char);
		if (!$glyph) throw new \RuntimeException("Character $char is not in the font");
		return $glyph;
	}

	private function string(string $text, string $variant, int $level): Box {
		$scale = $this->scale($level);
		$box = new Box();
		foreach (mb_str_split($text) as $char) {
			if (preg_match('/^[\s\x{A0}]$/u', $char)) {
				$box->width += 0.25 * $scale;
				continue;
			}
			$this->addGlyph($box, $this->glyph($char, $variant), $scale);
		}
		return $box;
	}

	private function addGlyph(Box $box, array $glyph, float $scale): void {
		$box->addPath($glyph['path'], $box->width, 0, $scale);
		$box->width += $glyph['advance'] * $scale;
		$box->height = max($box->height, $glyph['box'][3] * $scale);
		$box->depth = max($box->depth, -$glyph['box'][1] * $scale);
	}

	private function identifier(\DOMElement $node, int $level): Box {
		$text = self::text($node);
		$variant = $node->getAttribute('mathvariant') ?: (mb_strlen($text) === 1 ? 'italic' : 'normal');
		$box = $this->string($text, $variant, $level);
		// Italic correction: the letter must not touch what follows it
		if (mb_strlen($text) === 1 && strpos($variant, 'italic') !== false) {
			$glyph = $this->glyph($text, $variant);
			$scale = $this->scale($level);
			$shift = max(0, -$glyph['box'][0] - 0.02) * $scale;
			$width = max($box->width, ($glyph['box'][2] + 0.02) * $scale) + $shift;
			if ($shift > 0) $box = (new Box($width, $box->height, $box->depth))->addPath($glyph['path'], $shift, 0, $scale);
			$box->width = $width;
		}
		return $box;
	}

	private function operator(\DOMElement $node, int $level, bool $display): Box {
		$text = self::text($node);
		$scale = $this->scale($level);
		if ($text === '' || preg_match('/^[\x{2061}-\x{2064}]+$/u', $text)) return new Box();
		if (mb_strlen($text) === 1 && mb_strpos(self::LARGE, $text) !== false) {
			$isIntegral = mb_strpos(self::INTEGRALS, $text) !== false;
			$isLarge = $display && $node->getAttribute('largeop') !== 'false';
			$glyph = $this->glyph($text);
			$glyphHeight = $glyph['box'][3] - $glyph['box'][1];
			$size = ($isLarge ? ($isIntegral ? 2.2 : 1.4) : ($isIntegral ? 1.15 : 1)) * $scale;
			$factor = $size / $glyphHeight;
			// Centered on the axis
			$y = self::AXIS * $scale - ($glyph['box'][3] + $glyph['box'][1]) / 2 * $factor;
			$width = ($glyph['box'][2] - $glyph['box'][0]) * $factor;
			$margin = 0.03 * $scale;
			return (new Box($width + 2 * $margin, self::AXIS * $scale + $size / 2, $size / 2 - self::AXIS * $scale))->addPath($glyph['path'], $margin - $glyph['box'][0] * $factor, $y, $factor);
		}
		if ($node->hasAttribute('minsize')) {
			$size = self::length($node->getAttribute('minsize'), $scale, $scale);
			return $this->delimiter($text, $size / 2 + self::AXIS * $scale, $size / 2 - self::AXIS * $scale, $scale);
		}
		if (preg_match('/^[a-z]{2,}$/i', $text)) return $this->string($text, 'normal', $level);
		if ($text === '_') return new Box();
		$box = $this->string(strtr($text, ['-' => '−', '*' => '∗']), $node->getAttribute('mathvariant') ?: 'normal', $level);
		return $box;
	}

	// Rows

	/** Class of an element for the spaces of the row */
	private function classOf(\DOMElement $node): string {
		$children = self::elements($node);
		switch ($node->localName) {
			case 'mo':
				$text = self::text($node);
				if ($text === '' || preg_match('/^[\x{2061}-\x{2064}]+$/u', $text)) return 'none';
				if ($node->getAttribute('form') === 'prefix') return 'open';
				if ($node->getAttribute('form') === 'postfix') return $text === '!' ? 'close' : 'close';
				if (isset(self::PAIRS[$text])) return self::PAIRS[$text];
				if (mb_strpos(self::LARGE, $text) !== false) return 'op';
				if ($text === 'mod' || mb_strpos(self::BINARY, $text) !== false) return 'bin';
				if (mb_strpos(self::RELATIONS, $text) !== false) return 'rel';
				if ($text === ',' || $text === ';') return 'punct';
				return 'ord';
			case 'mi':
				return mb_strlen(self::text($node)) > 1 && in_array($node->getAttribute('mathvariant'), ['', 'normal'], true) && $this->isFunction($node) ? 'op' : 'ord';
			case 'msub': case 'msup': case 'msubsup': case 'munder': case 'mover': case 'munderover':
				return $children ? $this->classOf($children[0]) : 'ord';
			case 'mspace': return 'none';
			case 'mfrac': return 'inner';
			case 'mrow': case 'mstyle':
				if (count($children) === 1) return $this->classOf($children[0]);
				$first = $children[0] ?? null;
				return $first && $first->localName === 'mo' && $first->getAttribute('fence') === 'true' ? 'inner' : 'ord';
			default: return 'ord';
		}
	}

	/** Names of functions are followed by U+2061 (function application), maybe after their scripts */
	private function isFunction(\DOMElement $node): bool {
		while ($node->parentNode instanceof \DOMElement) {
			for ($next = $node->nextSibling; $next && !$next instanceof \DOMElement;) $next = $next->nextSibling;
			if ($next && $next->localName === 'mo' && $next->textContent === "\u{2061}") return true;
			if (!in_array($node->parentNode->localName, ['msub', 'msup', 'msubsup', 'munder', 'mover', 'munderover'], true)) return false;
			$node = $node->parentNode;
		}
		return false;
	}

	/** @param \DOMElement[] $nodes */
	private function row(array $nodes, int $level, bool $display): Box {
		$isStretchy = function (\DOMElement $node): bool {
			if ($node->localName !== 'mo' || $node->hasAttribute('minsize')) return false;
			$text = self::text($node);
			if ($node->getAttribute('stretchy') === 'false') return false;
			return isset(self::PAIRS[$text]) || in_array($text, ['|', '‖', '∣', '∥'], true) && $node->getAttribute('stretchy') === 'true' || ($node->getAttribute('stretchy') === 'true' && in_array($text, ['/', '\\', '↑', '↓', '↕'], true));
		};
		$scale = $this->scale($level);
		$boxes = [];
		$height = $depth = 0;
		foreach ($nodes as $i => $node) {
			if ($isStretchy($node)) continue;
			$boxes[$i] = $this->layout($node, $level, $display);
			$height = max($height, $boxes[$i]->height);
			$depth = max($depth, $boxes[$i]->depth);
		}
		foreach ($nodes as $i => $node) {
			if (!isset($boxes[$i])) $boxes[$i] = $this->delimiter(self::text($node), $height, $depth, $scale);
		}

		// An operator between nothing and something is a sign: "−x", "(−x", "= −x"
		$classes = array_map(fn ($node) => $this->classOf($node), $nodes);
		$previous = null;
		foreach ($classes as $i => $class) {
			if ($class === 'none') continue;
			if ($class === 'bin' && ($previous === null || in_array($classes[$previous], ['bin', 'op', 'rel', 'open', 'punct'], true))) $classes[$i] = 'ord';
			if (in_array($classes[$i], ['rel', 'close', 'punct'], true) && $previous !== null && $classes[$previous] === 'bin') $classes[$previous] = 'ord';
			$previous = $i;
		}
		if ($previous !== null && $classes[$previous] === 'bin') $classes[$previous] = 'ord';

		$row = new Box();
		$last = null;
		foreach ($nodes as $i => $node) {
			if ($classes[$i] !== 'none') {
				$space = $last ? (self::SPACES[$last][$classes[$i]] ?? 0) : 0;
				if ($space < 0) $space = $level > 0 ? 0 : -$space;
				$row->width += $space / 18 * $scale;
				$last = $classes[$i];
			}
			$x = $row->width;
			$row->add($boxes[$i], $x);
			// A negative space goes back
			$row->width = $x + $boxes[$i]->width;
		}
		return $row;
	}

	// Delimiters

	/** Delimiter that covers a content of the given height and depth, centered on the axis */
	private function delimiter(string $char, float $height, float $depth, float $scale): Box {
		$axis = self::AXIS * $scale;
		$half = max($height - $axis, $depth + $axis);
		$glyph = $this->glyph($char === '∣' ? '|' : $char);
		$natural = ($glyph['box'][3] - $glyph['box'][1]) * $scale;
		$size = 2 * $half * 0.95;
		if ($size <= $natural * 1.15) {
			$box = new Box();
			$this->addGlyph($box, $glyph, $scale);
			return $box;
		}

		// Thickness and width grow slowly with the size
		$growth = min(1.8, 1 + 0.18 * ($size / $scale - 1));
		$thin = 0.05 * $scale * $growth;
		$thick = 0.095 * $scale * $growth;
		$margin = 0.06 * $scale;
		$top = $axis + $size / 2;
		$bottom = $axis - $size / 2;
		$middle = $axis;
		$paths = [];
		$rectangle = fn ($x, $y, $w, $h) => [['M', $x, $y], ['L', $x + $w, $y], ['L', $x + $w, $y + $h], ['L', $x, $y + $h], ['Z']];
		$mirror = in_array($char, [')', ']', '}', '⟩', '⌉', '⌋'], true);
		switch ($char) {
			case '(': case ')':
				$width = min(0.75 * $scale, 0.2 * $scale + 0.1 * $size);
				$bend = $width / 0.75;
				$paths[] = [['M', $width, $top], ['C', $width - $bend, $top - $size * 0.27, $width - $bend, $bottom + $size * 0.27, $width, $bottom],
					['L', $width + $thin * 0.3, $bottom + $thin * 0.4], ['C', $width - $bend + $thick * 1.33, $bottom + $size * 0.28, $width - $bend + $thick * 1.33, $top - $size * 0.28, $width + $thin * 0.3, $top - $thin * 0.4], ['Z']];
				$width += $thin * 0.3;
				break;
			case '[': case ']': case '⌈': case '⌉': case '⌊': case '⌋':
				$width = (0.2 + 0.03 * $growth) * $scale;
				$paths[] = $rectangle(0, $bottom, $thick * 0.75, $size);
				if (!in_array($char, ['⌊', '⌋'], true)) $paths[] = $rectangle(0, $top - $thin, $width, $thin);
				if (!in_array($char, ['⌈', '⌉'], true)) $paths[] = $rectangle(0, $bottom, $width, $thin);
				break;
			case '{': case '}':
				$width = min(0.7 * $scale, 0.3 * $scale + 0.06 * $size);
				$center = $width / 2;
				$curve = min($size / 4, 0.5 * $scale);
				$half = $thick / 2;
				$paths[] = [
					['M', $width, $top], ['C', $center, $top, $center - $half, $top - $curve * 0.45, $center - $half, $top - $curve],
					['L', $center - $half, $middle + $curve], ['C', $center - $half, $middle + $curve * 0.35, $center - $half * 2, $middle + $thin * 0.4, 0, $middle],
					['C', $center - $half * 2, $middle - $thin * 0.4, $center - $half, $middle - $curve * 0.35, $center - $half, $middle - $curve],
					['L', $center - $half, $bottom + $curve], ['C', $center - $half, $bottom + $curve * 0.45, $center, $bottom, $width, $bottom],
					['L', $width, $bottom + $thin * 0.5], ['C', $center + $half * 1.6, $bottom + $thin, $center + $half, $bottom + $curve * 0.55, $center + $half, $bottom + $curve],
					['L', $center + $half, $middle - $curve], ['C', $center + $half, $middle - $curve * 0.45, $center, $middle - $thin, $thick, $middle],
					['C', $center, $middle + $thin, $center + $half, $middle + $curve * 0.45, $center + $half, $middle + $curve],
					['L', $center + $half, $top - $curve], ['C', $center + $half, $top - $curve * 0.55, $center + $half * 1.6, $top - $thin, $width, $top - $thin * 0.5], ['Z'],
				];
				break;
			case '⟨': case '⟩':
				$width = min(0.6 * $scale, 0.18 * $scale + 0.12 * $size);
				$paths[] = [['M', $width - $thin, $top], ['L', 0, $middle], ['L', $width - $thin, $bottom], ['L', $width, $bottom + $thin * 0.3], ['L', $thin * 1.2, $middle], ['L', $width, $top - $thin * 0.3], ['Z']];
				break;
			case '|': case '∣':
				$width = $thin;
				$paths[] = $rectangle(0, $bottom, $thin, $size);
				break;
			case '‖': case '∥':
				$width = $thin * 4.5;
				$paths[] = $rectangle(0, $bottom, $thin, $size);
				$paths[] = $rectangle($thin * 3.5, $bottom, $thin, $size);
				break;
			default:
				// Bars and arrows: the character, larger
				$factor = $size / ($glyph['box'][3] - $glyph['box'][1]);
				$wide = $scale * min(1.5, $factor / $scale);
				$width = ($glyph['box'][2] - $glyph['box'][0]) * $wide;
				return (new Box($width + 2 * $margin, $top, -$bottom))->addPath($glyph['path'], $margin - $glyph['box'][0] * $wide, $bottom - $glyph['box'][1] * $factor, $wide, $factor);
		}
		$box = new Box($width + 2 * $margin, $top, -$bottom);
		foreach ($paths as $path) $box->addPath($path, $mirror ? $margin + $width : $margin, 0, $mirror ? -1 : 1, 1);
		return $box;
	}

	// Structures

	private function fraction(\DOMElement $node, \DOMElement $numerator, \DOMElement $denominator, int $level, bool $display): Box {
		$scale = $this->scale($level);
		$inner = $display ? $level : $level + 1;
		$top = $this->layout($numerator, $inner, false);
		$bottom = $this->layout($denominator, $inner, false);
		$axis = self::AXIS * $scale;
		if ($node->getAttribute('bevelled') === 'true') {
			$slash = $this->delimiter('/', $top->height + 0.2 * $scale, $bottom->depth + 0.2 * $scale, $scale);
			$box = (new Box())->add($top, 0, 0.2 * $scale);
			$box->add($slash, $box->width);
			return $box->add($bottom, $box->width, -0.2 * $scale);
		}
		$thickness = self::length($node->getAttribute('linethickness'), $scale, self::RULE * $scale);
		$gap = ($display ? 0.14 : 0.08) * $scale;
		$width = max($top->width, $bottom->width) + 0.12 * $scale;
		$margin = 0.06 * $scale;
		$box = new Box($width + 2 * $margin);
		$box->add($top, $margin + ($width - $top->width) / 2, max($axis + $thickness / 2 + $gap + $top->depth, ($display ? 0.62 : 0.38) * $scale));
		$box->add($bottom, $margin + ($width - $bottom->width) / 2, min($axis - $thickness / 2 - $gap - $bottom->height, ($display ? -0.62 : -0.32) * $scale));
		if ($thickness > 0) $box->addRectangle($margin, $axis - $thickness / 2, $width, $thickness);
		return $box;
	}

	private function radical(Box $content, ?Box $degree, int $level): Box {
		$scale = $this->scale($level);
		$rule = self::RULE * $scale;
		$gap = 0.09 * $scale;
		$top = max($content->height, self::X_HEIGHT * $scale) + $gap;
		$bottom = -max($content->depth, 0.02 * $scale) - 0.04 * $scale;
		$size = $top - $bottom;
		$width = min(0.85, 0.45 + 0.14 * $size / $scale) * $scale;
		$thick = 0.085 * $scale;
		$hook = $bottom + $size * 0.55;
		$sign = [
			['M', 0, $hook - 0.05 * $scale], ['L', $width * 0.28, $hook + 0.04 * $scale], ['L', $width * 0.53, $bottom + $thick * 1.6], ['L', $width - $rule * 0.5, $top + $rule], ['L', $width, $top + $rule],
			['L', $width, $top], ['L', $width * 0.53 + $rule * 0.4, $bottom], ['L', $width * 0.53 - $rule * 0.5, $bottom], ['L', $width * 0.2, $hook - 0.02 * $scale], ['L', $rule * 0.4, $hook - 0.09 * $scale], ['Z'],
		];
		$x = 0;
		$box = new Box();
		if ($degree) {
			$x = max(0, $degree->width - $width * 0.4);
			$box->add($degree, max(0, $width * 0.4 - $degree->width), $hook + 0.12 * $scale + $degree->depth);
		}
		$box->addPath($sign, $x, 0, 1, 1);
		$box->add($content, $x + $width + 0.03 * $scale);
		$box->addRectangle($x + $width - $rule * 0.2, $top, $content->width + 0.09 * $scale, $rule);
		$box->width = max($box->width, $x + $width + $content->width + 0.12 * $scale);
		$box->height = max($box->height, $top + $rule + 0.03 * $scale);
		$box->depth = max($box->depth, -$bottom);
		return $box;
	}

	private static function core(\DOMElement $node): \DOMElement {
		while (in_array($node->localName, ['mrow', 'mstyle'], true)) {
			$children = self::elements($node);
			if (count($children) !== 1) break;
			$node = $children[0];
		}
		return $node;
	}

	private function scripts(\DOMElement $base, ?\DOMElement $sub, ?\DOMElement $sup, int $level, bool $display): Box {
		$box = $this->layout($base, $level, $display);
		$core = self::core($base);
		$isIntegral = $core->localName === 'mo' && mb_strpos(self::INTEGRALS, self::text($core)) !== false && self::text($core) !== '';
		if ($sup && preg_match('/^[\x{2032}-\x{2034}]+$/u', self::text($sup))) {
			// Primes are already raised in the font
			$primes = $this->string(self::text($sup), 'normal', $level);
			$x = $box->width + 0.03 * $this->scale($level);
			if ($sub) $box = $this->attachScripts($box, $this->layout($sub, $level + 1, false), null, $level, true);
			return $box->add($primes, $x, $core->localName === 'mi' ? 0 : max(0, $box->height - 0.7 * $this->scale($level)));
		}
		return $this->attachScripts($box, $sub ? $this->layout($sub, $level + 1, false) : null, $sup ? $this->layout($sup, $level + 1, false) : null, $level, in_array($core->localName, ['mi', 'mn', 'mtext'], true), $isIntegral);
	}

	private function attachScripts(Box $base, ?Box $sub, ?Box $sup, int $level, bool $isCharacter, bool $isIntegral = false): Box {
		$scale = $this->scale($level);
		$up = max(0.4 * $scale, $isCharacter ? 0 : $base->height - 0.28 * $scale);
		$down = max(0.17 * $scale, $isCharacter ? 0 : $base->depth + 0.05 * $scale);
		if ($sup) $up = max($up, $sup->depth + 0.12 * $scale);
		if ($sub) $down = max($down, $sub->height - 0.36 * $scale, $sup ? 0.24 * $scale : 0);
		if ($sub && $sup) {
			$missing = 0.15 * $scale - (($up - $sup->depth) - ($sub->height - $down));
			if ($missing > 0) {
				$up += $missing / 2;
				$down += $missing / 2;
			}
		}
		$box = (new Box())->add($base);
		$x = $base->width;
		$slant = $isIntegral ? min(0.3 * $scale, ($base->height + $base->depth) * 0.13) : 0;
		if ($sup) $box->add($sup, $x + 0.02 * $scale + $slant * 0.3, $up);
		if ($sub) $box->add($sub, max(0, $x - $slant), -$down);
		$box->width += 0.04 * $scale;
		return $box;
	}

	private function multiscripts(array $children, int $level, bool $display): Box {
		$base = array_shift($children);
		if (!$base) return new Box();
		$after = $before = [];
		$list = &$after;
		foreach ($children as $child) {
			if ($child->localName === 'mprescripts') {
				$list = &$before;
				continue;
			}
			$list[] = $this->layout($child, $level + 1, false);
		}
		$row = new Box();
		foreach (array_chunk($before, 2) as $pair) {
			$widths = max($pair[0]->width, isset($pair[1]) ? $pair[1]->width : 0);
			$scripts = $this->attachScripts(new Box(), $pair[0], $pair[1] ?? null, $level, true);
			$x = $row->width;
			$row->add($scripts, $x);
			$row->width = $x + $widths;
		}
		$box = $this->layout($base, $level, $display);
		foreach (array_chunk($after, 2) as $pair) $box = $this->attachScripts($box, $pair[0], $pair[1] ?? null, $level, true);
		$x = $row->width;
		return $row->add($box, $x);
	}

	private function limits(\DOMElement $base, ?\DOMElement $under, ?\DOMElement $over, int $level, bool $display): Box {
		$scale = $this->scale($level);
		$core = self::core($base);
		// Limits of a sum in the line of the text go at its side
		if (!$display && $core->localName === 'mo' && $core->getAttribute('movablelimits') === 'true') return $this->scripts($base, $under, $over, $level, $display);

		$bottom = $under ? $this->layout($under, $level + 1, false) : null;
		$top = $over ? $this->layout($over, $level + 1, false) : null;
		$isStretchy = fn (?\DOMElement $node) => $node && $node->localName === 'mo' && $node->getAttribute('stretchy') !== 'false' && in_array(self::text($node), ['⏟', '⏞', '_', '¯', '‾', '→', '←', '↔'], true);
		$margin = 0.12 * $scale;

		if ($isStretchy($core)) {
			// Arrow with text above or below
			$width = max($top ? $top->width : 0, $bottom ? $bottom->width : 0, 0.8 * $scale) + 0.5 * $scale;
			$middle = $this->horizontal(self::text($core), $width, $scale);
			$middle = (new Box($width))->add($middle, 0, self::AXIS * $scale - $middle->height / 2);
		} else {
			$middle = $this->layout($base, $level, $display);
		}
		if ($isStretchy($under)) {
			$bottom = $this->horizontal(self::text($under), $middle->width, $scale);
			$margin = 0.09 * $scale;
		}
		if ($isStretchy($over)) {
			$top = $this->horizontal(self::text($over), $middle->width, $scale);
			$margin = 0.09 * $scale;
		}
		$width = max($middle->width, $top ? $top->width : 0, $bottom ? $bottom->width : 0);
		$box = (new Box($width))->add($middle, ($width - $middle->width) / 2);
		if ($top) $box->add($top, ($width - $top->width) / 2, $middle->height + $margin + $top->depth);
		if ($bottom) $box->add($bottom, ($width - $bottom->width) / 2, -$middle->depth - $margin - $bottom->height);
		return $box;
	}

	private function accent(\DOMElement $base, \DOMElement $mark, int $level, bool $display): Box {
		$scale = $this->scale($level);
		$content = $this->layout($base, $level, $display);
		$text = strtr(self::text($mark), ['^' => 'ˆ', '~' => '˜', '‾' => '¯', '⃗' => '→']);
		$isWide = $mark->getAttribute('stretchy') === 'true';
		$y = max($content->height, self::X_HEIGHT * $scale) + 0.07 * $scale;
		$core = self::core($base);
		// The top of an italic letter is to the right of its center
		$shift = !$isWide && $core->localName === 'mi' && mb_strlen(self::text($core)) === 1 ? 0.05 * $scale : 0;
		$box = (new Box())->add($content);
		if (in_array($text, ['→', '←', '↔', '¯'], true)) {
			$width = $isWide ? $content->width : ($text === '¯' ? min($content->width, 0.42 * $scale) : max(0.42 * $scale, min($content->width, 0.6 * $scale)));
			$line = $this->horizontal($text, $width, $scale * ($isWide ? 1 : 0.75));
			return $box->add($line, max(0, ($content->width - $width) / 2 + $shift), $y);
		}
		$count = 1;
		if ($text === '⃛') [$text, $count] = ['˙', 3];
		$glyph = $this->glyph($text);
		$glyphWidth = ($glyph['box'][2] - $glyph['box'][0]) * $scale;
		$stretch = $isWide ? max(1, min(4, $content->width * 0.9 / $glyphWidth)) : 1;
		$step = $glyphWidth * 1.35;
		$width = $glyphWidth * $stretch + ($count - 1) * $step;
		$x = ($content->width - $width) / 2 + $shift;
		$markBox = new Box(0, ($glyph['box'][3] - $glyph['box'][1]) * $scale);
		for ($i = 0; $i < $count; $i++) $markBox->addPath($glyph['path'], $i * $step - $glyph['box'][0] * $scale * $stretch, -$glyph['box'][1] * $scale, $scale * $stretch, $scale);
		return $box->add($markBox, $x, $y);
	}

	/** Lines, arrows and braces as wide as their content */
	private function horizontal(string $char, float $width, float $scale): Box {
		$rule = self::RULE * $scale;
		if (in_array($char, ['¯', '‾', '_'], true)) return (new Box($width, $rule))->addRectangle(0, 0, $width, $rule);
		if (in_array($char, ['→', '←', '↔'], true)) {
			$head = min(0.2 * $scale, $width * 0.45);
			$half = 0.1 * $scale;
			$box = new Box($width, 2 * $half);
			$tip = [['M', 0, 0], ['Q', -$head * 0.55, $half * 0.3, -$head, $half], ['L', -$head * 0.72, 0], ['L', -$head, -$half], ['Q', -$head * 0.55, -$half * 0.3, 0, 0], ['Z']];
			if ($char !== '←') $box->addPath($tip, $width, $half, 1, 1);
			if ($char !== '→') $box->addPath($tip, 0, $half, -1, 1);
			$start = $char === '→' ? 0 : $head * 0.6;
			$end = $char === '←' ? $width : $width - $head * 0.6;
			return $box->addRectangle($start, $half - $rule / 2, $end - $start, $rule);
		}
		// Brace: up, with the point outwards
		$height = 0.24 * $scale;
		$thick = 0.07 * $scale;
		$thin = 0.03 * $scale;
		$center = $width / 2;
		$curve = min($width / 4, 0.3 * $scale);
		$line = $height * 0.5;
		$brace = [
			['M', 0, 0], ['C', 0, $line, $curve * 0.5, $line + $thick / 2, $curve, $line + $thick / 2], ['L', $center - $curve, $line + $thick / 2], ['C', $center - $curve * 0.4, $line + $thick / 2, $center - $thin, $line + $thick, $center, $height],
			['C', $center + $thin, $line + $thick, $center + $curve * 0.4, $line + $thick / 2, $center + $curve, $line + $thick / 2], ['L', $width - $curve, $line + $thick / 2], ['C', $width - $curve * 0.5, $line + $thick / 2, $width, $line, $width, 0],
			['L', $width - $thin, 0], ['C', $width - $thin * 2, $line - $thick * 0.4, $width - $curve * 0.6, $line - $thick / 2, $width - $curve, $line - $thick / 2], ['L', $center + $curve, $line - $thick / 2],
			['C', $center + $curve * 0.4, $line - $thick / 2, $center + $thin, $line, $center, $line + $thick], ['C', $center - $thin, $line, $center - $curve * 0.4, $line - $thick / 2, $center - $curve, $line - $thick / 2],
			['L', $curve, $line - $thick / 2], ['C', $curve * 0.6, $line - $thick / 2, $thin * 2, $line - $thick * 0.4, $thin, 0], ['Z'],
		];
		$box = new Box($width, $height);
		return $char === '⏟' ? $box->addPath($brace, 0, $height, 1, -1) : $box->addPath($brace, 0, 0, 1, 1);
	}

	private function enclose(\DOMElement $node, Box $content, int $level): Box {
		if (!in_array($node->getAttribute('notation'), ['box', 'roundedbox'], true)) throw new \RuntimeException('Unknown notation');
		$scale = $this->scale($level);
		$padding = 0.2 * $scale;
		$rule = self::RULE * $scale;
		$width = $content->width + 2 * $padding;
		$bottom = -$content->depth - $padding;
		$height = $content->height + $content->depth + 2 * $padding;
		$box = new Box($width, $content->height + $padding, $content->depth + $padding);
		$box->add($content, $padding, 0, false);
		return $box->addRectangle(0, $bottom, $width, $rule)->addRectangle(0, $bottom + $height - $rule, $width, $rule)->addRectangle(0, $bottom, $rule, $height)->addRectangle($width - $rule, $bottom, $rule, $height);
	}

	private function mfenced(\DOMElement $node, array $children, int $level, bool $display): Box {
		$document = $node->ownerDocument;
		$operator = function (string $text, bool $stretchy) use ($document): \DOMElement {
			$element = $document->createElementNS(self::NAMESPACE, 'mo');
			$element->appendChild($document->createTextNode($text));
			$element->setAttribute('stretchy', $stretchy ? 'true' : 'false');
			return $element;
		};
		$separators = mb_str_split(preg_replace('/\s/', '', $node->hasAttribute('separators') ? $node->getAttribute('separators') : ','));
		$open = $node->hasAttribute('open') ? trim($node->getAttribute('open')) : '(';
		$close = $node->hasAttribute('close') ? trim($node->getAttribute('close')) : ')';
		$nodes = $open === '' ? [] : [$operator($open, true)];
		foreach ($children as $i => $child) {
			if ($i > 0 && $separators) $nodes[] = $operator($separators[min($i - 1, count($separators) - 1)], false);
			$nodes[] = $child;
		}
		if ($close !== '') $nodes[] = $operator($close, true);
		return $this->row($nodes, $level, $display);
	}

	private function table(\DOMElement $node, int $level, bool $display): Box {
		$scale = $this->scale($level);
		$cellDisplay = $node->getAttribute('displaystyle') === 'true';
		$rows = [];
		$widths = [];
		foreach (self::elements($node) as $rowNode) {
			$row = [];
			foreach (self::elements($rowNode) as $i => $cell) {
				if ($cell->localName !== 'mtd') continue;
				$box = $this->row(self::elements($cell), $level, $cellDisplay);
				$row[] = [$box, $cell->getAttribute('columnalign') ?: $rowNode->getAttribute('columnalign')];
				$column = count($row) - 1;
				$widths[$column] = max($widths[$column] ?? 0, $box->width);
			}
			$rows[] = $row;
		}
		if (!$widths) return new Box();
		$list = fn (string $name, string $default) => preg_split('/\s+/', trim($node->getAttribute($name) ?: $default));
		$aligns = $list('columnalign', 'center');
		$spacings = $list('columnspacing', '0.8em');
		$rowSpacing = self::length($list('rowspacing', '0.4em')[0], $scale, 0.4 * $scale);

		// Total height, to center the table on the axis
		$heights = $depths = [];
		foreach ($rows as $i => $row) {
			$heights[$i] = max(array_merge([0.7 * $scale], array_map(fn ($cell) => $cell[0]->height, $row)));
			$depths[$i] = max(array_merge([0.25 * $scale], array_map(fn ($cell) => $cell[0]->depth, $row)));
		}
		$total = array_sum($heights) + array_sum($depths) + (count($rows) - 1) * $rowSpacing;
		$y = self::AXIS * $scale + $total / 2;
		$table = new Box(0, $y, $total - $y);
		foreach ($rows as $i => $row) {
			$baseline = $y - $heights[$i];
			$x = 0;
			foreach ($widths as $column => $width) {
				if ($column > 0) $x += self::length($spacings[($column - 1) % max(1, count($spacings))], $scale, 0.8 * $scale);
				if (isset($row[$column])) {
					[$box, $align] = $row[$column];
					$align = $align ?: ($aligns[$column] ?? end($aligns));
					$offset = $align === 'left' ? 0 : ($align === 'right' ? $width - $box->width : ($width - $box->width) / 2);
					$table->add($box, $x + $offset, $baseline, false);
				}
				$x += $width;
			}
			$table->width = max($table->width, $x);
			$y = $baseline - $depths[$i] - $rowSpacing;
		}
		return $table;
	}
}
