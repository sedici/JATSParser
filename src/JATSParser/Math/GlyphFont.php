<?php namespace JATSParser\Math;

/**
 * Reads the outlines of the glyphs of a TrueType font, to draw them as vector paths
 */
class GlyphFont {

	private $data;
	private $tables = [];
	private $unitsPerEm;
	private $longOffsets;
	private $metricsCount;
	private $cmapOffset;
	private $cmapFormat;
	private $glyphs = [];

	/** @var self[] */
	private static $fonts = [];

	public static function load(string $path): self {
		return self::$fonts[$path] ??= new self($path);
	}

	private function __construct(string $path) {
		$this->data = @file_get_contents($path);
		if (!$this->data) throw new \RuntimeException("Font not found: $path");
		for ($i = 0, $count = $this->u16(4); $i < $count; $i++) {
			$this->tables[substr($this->data, 12 + $i * 16, 4)] = $this->u32(12 + $i * 16 + 8);
		}
		$this->unitsPerEm = $this->u16($this->tables['head'] + 18);
		$this->longOffsets = $this->u16($this->tables['head'] + 50) === 1;
		$this->metricsCount = $this->u16($this->tables['hhea'] + 34);

		$cmap = $this->tables['cmap'];
		for ($i = 0, $count = $this->u16($cmap + 2); $i < $count; $i++) {
			$offset = $cmap + $this->u32($cmap + 4 + $i * 8 + 4);
			$format = $this->u16($offset);
			if ($format === 12 || ($format === 4 && $this->cmapFormat !== 12)) {
				$this->cmapOffset = $offset;
				$this->cmapFormat = $format;
			}
		}
		if (!$this->cmapOffset) throw new \RuntimeException('Font without Unicode map');
	}

	/**
	 * @return array|null ['advance' => width, 'path' => [['M', x, y], ['L', x, y], ['Q', cx, cy, x, y], ['Z']], 'box' => [xMin, yMin, xMax, yMax]]
	 *   in em, with y upwards; null if the font does not have the character
	 */
	public function glyph(string $char): ?array {
		if (!array_key_exists($char, $this->glyphs)) {
			$index = $this->index(mb_ord($char, 'UTF-8'));
			$this->glyphs[$char] = $index ? $this->read($index) : null;
		}
		return $this->glyphs[$char];
	}

	private function u16(int $offset): int {
		return (ord($this->data[$offset]) << 8) | ord($this->data[$offset + 1]);
	}

	private function s16(int $offset): int {
		$value = $this->u16($offset);
		return $value >= 0x8000 ? $value - 0x10000 : $value;
	}

	private function u32(int $offset): int {
		return ($this->u16($offset) << 16) | $this->u16($offset + 2);
	}

	private function index(int $code): int {
		$offset = $this->cmapOffset;
		if ($this->cmapFormat === 12) {
			for ($low = 0, $high = $this->u32($offset + 12) - 1; $low <= $high;) {
				$middle = intdiv($low + $high, 2);
				$group = $offset + 16 + $middle * 12;
				if ($code < $this->u32($group)) $high = $middle - 1;
				elseif ($code > $this->u32($group + 4)) $low = $middle + 1;
				else return $this->u32($group + 8) + $code - $this->u32($group);
			}
			return 0;
		}
		if ($code > 0xFFFF) return 0;
		$segments = $this->u16($offset + 6);
		for ($i = 0; $i < $segments; $i += 2) {
			if ($code > $this->u16($offset + 14 + $i)) continue;
			$start = $this->u16($offset + 16 + $segments + $i);
			if ($code < $start) return 0;
			$delta = $this->u16($offset + 16 + 2 * $segments + $i);
			$rangeOffset = $offset + 16 + 3 * $segments + $i;
			$range = $this->u16($rangeOffset);
			if ($range === 0) return ($code + $delta) & 0xFFFF;
			$glyph = $this->u16($rangeOffset + $range + 2 * ($code - $start));
			return $glyph ? ($glyph + $delta) & 0xFFFF : 0;
		}
		return 0;
	}

	private function read(int $index): array {
		$metric = $this->tables['hmtx'] + 4 * min($index, $this->metricsCount - 1);
		$em = $this->unitsPerEm;
		$path = [];
		$box = null;
		foreach ($this->contours($index) as $points) {
			$path = array_merge($path, $this->contourPath($points, $em, $box));
		}
		return ['advance' => $this->u16($metric) / $em, 'path' => $path, 'box' => $box ?? [0, 0, 0, 0]];
	}

	/** Quadratic curves of a contour: between two points out of the curve there is one in the curve, in the middle */
	private function contourPath(array $points, int $em, ?array &$box): array {
		$count = count($points);
		if ($count < 2) return [];
		$start = null;
		foreach ($points as $i => $point) {
			if ($point[2]) {
				$start = $i;
				break;
			}
		}
		if ($start === null) {
			array_unshift($points, [($points[0][0] + $points[$count - 1][0]) / 2, ($points[0][1] + $points[$count - 1][1]) / 2, true]);
			$start = 0;
			$count++;
		}
		$path = [];
		$add = function (string $command, array $numbers) use (&$path, &$box, $em) {
			foreach ($numbers as $i => $number) {
				$numbers[$i] = $number / $em;
				$side = $i % 2;
				if ($box === null) $box = [INF, INF, -INF, -INF];
				$box[$side] = min($box[$side], $numbers[$i]);
				$box[$side + 2] = max($box[$side + 2], $numbers[$i]);
			}
			$path[] = array_merge([$command], $numbers);
		};
		$add('M', [$points[$start][0], $points[$start][1]]);
		$control = null;
		for ($i = 1; $i <= $count; $i++) {
			[$x, $y, $isOnCurve] = $points[($start + $i) % $count];
			if ($isOnCurve) {
				if ($control) $add('Q', [$control[0], $control[1], $x, $y]);
				else $add('L', [$x, $y]);
				$control = null;
			} else {
				if ($control) $add('Q', [$control[0], $control[1], ($control[0] + $x) / 2, ($control[1] + $y) / 2]);
				$control = [$x, $y];
			}
		}
		$path[] = ['Z'];
		return $path;
	}

	/** @return array[] contours, each one a list of [x, y, is on the curve] in font units */
	private function contours(int $index, int $depth = 0): array {
		$loca = $this->tables['loca'];
		$start = $this->longOffsets ? $this->u32($loca + 4 * $index) : 2 * $this->u16($loca + 2 * $index);
		$end = $this->longOffsets ? $this->u32($loca + 4 * $index + 4) : 2 * $this->u16($loca + 2 * $index + 2);
		if ($start === $end || $depth > 5) return [];
		$p = $this->tables['glyf'] + $start;
		$contourCount = $this->s16($p);
		$p += 10;
		if ($contourCount < 0) return $this->compositeContours($p, $depth);

		$ends = [];
		for ($i = 0; $i < $contourCount; $i++, $p += 2) $ends[] = $this->u16($p);
		$count = $contourCount ? end($ends) + 1 : 0;
		$p += 2 + $this->u16($p);
		$flags = [];
		while (count($flags) < $count) {
			$flag = ord($this->data[$p++]);
			$flags[] = $flag;
			if ($flag & 8) {
				for ($repeat = ord($this->data[$p++]); $repeat > 0; $repeat--) $flags[] = $flag;
			}
		}
		$coordinates = [];
		foreach ([[2, 16], [4, 32]] as $axis => [$short, $same]) {
			$value = 0;
			for ($i = 0; $i < $count; $i++) {
				if ($flags[$i] & $short) {
					$delta = ord($this->data[$p++]);
					$value += $flags[$i] & $same ? $delta : -$delta;
				} elseif (!($flags[$i] & $same)) {
					$value += $this->s16($p);
					$p += 2;
				}
				$coordinates[$axis][$i] = $value;
			}
		}
		$contours = [];
		$first = 0;
		foreach ($ends as $last) {
			$points = [];
			for ($i = $first; $i <= $last; $i++) $points[] = [$coordinates[0][$i], $coordinates[1][$i], (bool) ($flags[$i] & 1)];
			$contours[] = $points;
			$first = $last + 1;
		}
		return $contours;
	}

	private function compositeContours(int $p, int $depth): array {
		$contours = [];
		do {
			$flags = $this->u16($p);
			$component = $this->u16($p + 2);
			$p += 4;
			$dx = $dy = 0;
			if ($flags & 1) {
				if ($flags & 2) [$dx, $dy] = [$this->s16($p), $this->s16($p + 2)];
				$p += 4;
			} else {
				if ($flags & 2) {
					$dx = unpack('c', $this->data[$p])[1];
					$dy = unpack('c', $this->data[$p + 1])[1];
				}
				$p += 2;
			}
			[$a, $b, $c, $d] = [1, 0, 0, 1];
			if ($flags & 8) {
				$a = $d = $this->s16($p) / 16384;
				$p += 2;
			} elseif ($flags & 0x40) {
				[$a, $d] = [$this->s16($p) / 16384, $this->s16($p + 2) / 16384];
				$p += 4;
			} elseif ($flags & 0x80) {
				[$a, $b, $c, $d] = [$this->s16($p) / 16384, $this->s16($p + 2) / 16384, $this->s16($p + 4) / 16384, $this->s16($p + 6) / 16384];
				$p += 8;
			}
			foreach ($this->contours($component, $depth + 1) as $points) {
				$contours[] = array_map(fn ($point) => [$a * $point[0] + $c * $point[1] + $dx, $b * $point[0] + $d * $point[1] + $dy, $point[2]], $points);
			}
		} while ($flags & 0x20);
		return $contours;
	}
}
