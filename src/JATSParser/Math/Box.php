<?php namespace JATSParser\Math;

/**
 * Part of a formula already laid out: size and outlines. Units are em of the formula, with y upwards from the baseline.
 */
class Box {

	public $width;
	/** Extent above the baseline */
	public $height;
	/** Extent below the baseline */
	public $depth;
	/** @var array[] [x, y, horizontal scale, vertical scale, Box or path] */
	private $content = [];

	public function __construct(float $width = 0, float $height = 0, float $depth = 0) {
		$this->width = $width;
		$this->height = $height;
		$this->depth = $depth;
	}

	/** @param array $path see GlyphFont::glyph() */
	public function addPath(array $path, float $x = 0, float $y = 0, float $scaleX = 1, ?float $scaleY = null): self {
		if ($path) $this->content[] = [$x, $y, $scaleX, $scaleY ?? $scaleX, $path];
		return $this;
	}

	public function addRectangle(float $x, float $y, float $width, float $height): self {
		return $this->addPath([['M', $x, $y], ['L', $x + $width, $y], ['L', $x + $width, $y + $height], ['L', $x, $y + $height], ['Z']]);
	}

	/** Place another box; the size grows to contain it, unless $grow is false */
	public function add(Box $box, float $x = 0, float $y = 0, bool $grow = true): self {
		$this->content[] = [$x, $y, 1, 1, $box];
		if ($grow) {
			$this->width = max($this->width, $x + $box->width);
			$this->height = max($this->height, $y + $box->height);
			$this->depth = max($this->depth, $box->depth - $y);
		}
		return $this;
	}

	public function clear(): self {
		$this->content = [];
		return $this;
	}

	/** SVG path data, one per outline; $unit: SVG units per em, ($x, $y): position of the baseline */
	public function toPaths(float $unit, float $x, float $y): array {
		$paths = [];
		foreach ($this->content as [$dx, $dy, $scaleX, $scaleY, $item]) {
			if ($item instanceof Box) {
				$paths = array_merge($paths, $item->toPaths($unit, $x + $dx * $unit, $y - $dy * $unit));
				continue;
			}
			$data = '';
			foreach ($item as $step) {
				$data .= $step[0];
				for ($i = 1, $count = count($step); $i < $count; $i += 2) {
					$data .= ($i > 1 ? ' ' : '') . round($x + ($dx + $step[$i] * $scaleX) * $unit, 1) . ' ' . round($y - ($dy + $step[$i + 1] * $scaleY) * $unit, 1);
				}
			}
			$paths[] = $data;
		}
		return $paths;
	}
}
