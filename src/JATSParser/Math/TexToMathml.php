<?php namespace JATSParser\Math;

/**
 * Translates TeX math (the subset used in articles: what Word equations, Texture and the usual LaTeX formulas
 * need) into presentation MathML.
 *
 * convert() returns null when the formula has a command that is not known or is not well formed: the caller then
 * shows the TeX source, which is better than a wrong formula.
 */
class TexToMathml {

	private const LETTERS = [
		'alpha' => 'α', 'beta' => 'β', 'gamma' => 'γ', 'delta' => 'δ', 'epsilon' => 'ϵ', 'varepsilon' => 'ε', 'zeta' => 'ζ', 'eta' => 'η', 'theta' => 'θ',
		'vartheta' => 'ϑ', 'iota' => 'ι', 'kappa' => 'κ', 'varkappa' => 'ϰ', 'lambda' => 'λ', 'mu' => 'μ', 'nu' => 'ν', 'xi' => 'ξ', 'omicron' => 'ο', 'pi' => 'π',
		'varpi' => 'ϖ', 'rho' => 'ρ', 'varrho' => 'ϱ', 'sigma' => 'σ', 'varsigma' => 'ς', 'tau' => 'τ', 'upsilon' => 'υ', 'phi' => 'ϕ', 'varphi' => 'φ',
		'chi' => 'χ', 'psi' => 'ψ', 'omega' => 'ω', 'imath' => 'ı', 'jmath' => 'ȷ', 'ell' => 'ℓ', 'partial' => '∂',
	];

	/** Letters and symbols written upright */
	private const UPRIGHT = [
		'Gamma' => 'Γ', 'Delta' => 'Δ', 'Theta' => 'Θ', 'Lambda' => 'Λ', 'Xi' => 'Ξ', 'Pi' => 'Π', 'Sigma' => 'Σ', 'Upsilon' => 'Υ', 'Phi' => 'Φ', 'Psi' => 'Ψ',
		'Omega' => 'Ω', 'infty' => '∞', 'nabla' => '∇', 'hbar' => 'ℏ', 'hslash' => 'ℏ', 'Re' => 'ℜ', 'Im' => 'ℑ', 'aleph' => 'ℵ', 'emptyset' => '∅', 'varnothing' => '∅',
		'forall' => '∀', 'exists' => '∃', 'nexists' => '∄', 'neg' => '¬', 'lnot' => '¬', 'top' => '⊤', 'bot' => '⊥', 'angle' => '∠', 'triangle' => '△', 'square' => '□', 'Box' => '□',
		'surd' => '√', 'prime' => '′', 'ldots' => '…', 'dots' => '…', 'dotsc' => '…', 'cdots' => '⋯', 'dotsb' => '⋯', 'dotsm' => '⋯', 'vdots' => '⋮', 'ddots' => '⋱', 'dagger' => '†', 'ddagger' => '‡',
		'S' => '§', 'P' => '¶', 'AA' => 'Å', 'degree' => '°', 'wp' => '℘', 'textdegree' => '°', 'backslash' => '\\', 'circledR' => '®', 'copyright' => '©', 'pounds' => '£', 'checkmark' => '✓',
	];

	private const OPERATORS = [
		'pm' => '±', 'mp' => '∓', 'times' => '×', 'div' => '÷', 'cdot' => '⋅', 'bullet' => '•', 'ast' => '∗', 'circ' => '∘', 'star' => '⋆', 'oplus' => '⊕', 'ominus' => '⊖', 'otimes' => '⊗',
		'odot' => '⊙', 'cup' => '∪', 'cap' => '∩', 'sqcup' => '⊔', 'sqcap' => '⊓', 'uplus' => '⊎', 'setminus' => '∖', 'smallsetminus' => '∖', 'wedge' => '∧', 'land' => '∧', 'vee' => '∨', 'lor' => '∨', 'wr' => '≀', 'amalg' => '⨿',
		'leq' => '≤', 'le' => '≤', 'geq' => '≥', 'ge' => '≥', 'll' => '≪', 'gg' => '≫', 'neq' => '≠', 'ne' => '≠', 'approx' => '≈', 'cong' => '≅', 'simeq' => '≃', 'sim' => '∼',
		'equiv' => '≡', 'propto' => '∝', 'doteq' => '≐', 'prec' => '≺', 'succ' => '≻', 'preceq' => '⪯', 'succeq' => '⪰', 'lesssim' => '≲', 'gtrsim' => '≳', 'leqslant' => '⩽', 'geqslant' => '⩾', 'asymp' => '≍', 'triangleq' => '≜',
		'in' => '∈', 'notin' => '∉', 'ni' => '∋', 'subset' => '⊂', 'supset' => '⊃', 'subseteq' => '⊆', 'supseteq' => '⊇', 'subsetneq' => '⊊', 'nsubseteq' => '⊈', 'therefore' => '∴', 'because' => '∵', 'perp' => '⊥', 'parallel' => '∥',
		'mid' => '∣', 'nmid' => '∤', 'vdash' => '⊢', 'dashv' => '⊣', 'models' => '⊨', 'vDash' => '⊨',
		'rightarrow' => '→', 'to' => '→', 'leftarrow' => '←', 'gets' => '←', 'leftrightarrow' => '↔', 'Rightarrow' => '⇒', 'Leftarrow' => '⇐', 'Leftrightarrow' => '⇔', 'iff' => '⟺', 'implies' => '⟹', 'impliedby' => '⟸', 'mapsto' => '↦',
		'uparrow' => '↑', 'downarrow' => '↓', 'updownarrow' => '↕', 'longrightarrow' => '⟶', 'longleftarrow' => '⟵', 'longleftrightarrow' => '⟷', 'Longrightarrow' => '⟹', 'Longleftrightarrow' => '⟺', 'rightleftharpoons' => '⇌', 'rightleftarrows' => '⇄',
		'hookrightarrow' => '↪', 'rightharpoonup' => '⇀', 'nearrow' => '↗', 'searrow' => '↘', 'colon' => ':', 'lbrace' => '{', 'rbrace' => '}', 'lbrack' => '[', 'rbrack' => ']',
		'langle' => '⟨', 'rangle' => '⟩', 'lceil' => '⌈', 'rceil' => '⌉', 'lfloor' => '⌊', 'rfloor' => '⌋', 'vert' => '|', 'lvert' => '|', 'rvert' => '|', 'Vert' => '‖', 'lVert' => '‖', 'rVert' => '‖',
	];

	private const LARGE = ['sum' => '∑', 'prod' => '∏', 'coprod' => '∐', 'bigcup' => '⋃', 'bigcap' => '⋂', 'bigvee' => '⋁', 'bigwedge' => '⋀', 'bigoplus' => '⨁', 'bigotimes' => '⨂', 'bigodot' => '⨀'];
	private const INTEGRALS = ['int' => '∫', 'iint' => '∬', 'iiint' => '∭', 'oint' => '∮'];
	private const FUNCTIONS = ['arccos', 'arcsin', 'arctan', 'arg', 'cos', 'cosh', 'cot', 'coth', 'csc', 'deg', 'dim', 'exp', 'hom', 'ker', 'lg', 'ln', 'log', 'sec', 'sin', 'sinh', 'tan', 'tanh'];
	private const LIMIT_FUNCTIONS = ['det' => 'det', 'gcd' => 'gcd', 'inf' => 'inf', 'lim' => 'lim', 'liminf' => 'lim inf', 'limsup' => 'lim sup', 'max' => 'max', 'min' => 'min', 'Pr' => 'Pr', 'sup' => 'sup'];
	private const ACCENTS = ['hat' => 'ˆ', 'widehat' => 'ˆ', 'tilde' => '˜', 'widetilde' => '˜', 'bar' => '¯', 'overline' => '¯', 'dot' => '˙', 'ddot' => '¨', 'dddot' => '⃛', 'acute' => '´', 'grave' => '`', 'breve' => '˘', 'check' => 'ˇ',
		'mathring' => '˚', 'vec' => '→', 'overrightarrow' => '→', 'overleftarrow' => '←', 'overleftrightarrow' => '↔'];
	private const WIDE = ['widehat', 'widetilde', 'overline', 'overrightarrow', 'overleftarrow', 'overleftrightarrow'];
	private const VARIANTS = ['mathrm' => 'normal', 'mathup' => 'normal', 'rm' => 'normal', 'mathbf' => 'bold', 'bf' => 'bold', 'mathit' => 'italic', 'it' => 'italic', 'boldsymbol' => 'bold-italic', 'bm' => 'bold-italic', 'mathbfit' => 'bold-italic', 'mathbb' => 'double-struck',
		'mathcal' => 'script', 'mathscr' => 'script', 'mathfrak' => 'fraktur', 'mathsf' => 'sans-serif', 'mathtt' => 'monospace'];
	private const TEXT = ['text', 'textrm', 'textnormal', 'mbox', 'hbox', 'textbf', 'textit', 'textsf', 'texttt'];
	private const SPACES = [',' => 0.167, ':' => 0.222, '>' => 0.222, ';' => 0.278, '!' => -0.167, ' ' => 0.25, 'quad' => 1, 'qquad' => 2, 'enspace' => 0.5, 'enskip' => 0.5, 'thinspace' => 0.167, 'medspace' => 0.222, 'thickspace' => 0.278, 'negthinspace' => -0.167, 'space' => 0.25, 'nobreakspace' => 0.25];
	private const IGNORED = ['limits', 'nolimits', 'nonumber', 'notag', 'displaylimits', 'allowbreak', 'nobreak', 'relax', 'hfill', 'hline'];
	private const MATRICES = ['matrix' => ['', ''], 'smallmatrix' => ['', ''], 'pmatrix' => ['(', ')'], 'bmatrix' => ['[', ']'], 'Bmatrix' => ['{', '}'], 'vmatrix' => ['|', '|'], 'Vmatrix' => ['‖', '‖']];
	private const NEGATED = ['=' => '≠', '∈' => '∉', '<' => '≮', '>' => '≯', '≤' => '≰', '≥' => '≱', '⊂' => '⊄', '⊆' => '⊈', '≡' => '≢', '∼' => '≁', '≈' => '≉', '∃' => '∄', '∣' => '∤', '∥' => '∦'];

	private const MAX_DEPTH = 60;

	private $tex;
	private $position = 0;
	private $length;
	private $display;
	private $variant = null;
	private $depth = 0;

	private function __construct(string $tex, bool $display) {
		$this->tex = $tex;
		$this->length = strlen($tex);
		$this->display = $display;
	}

	/**
	 * @return string|null <math> element, with the TeX source as annotation
	 */
	public static function convert(string $tex, bool $display = false): ?string {
		// Comments and numbers of equation are not part of the formula
		$source = trim(preg_replace(['/(?<!\\\\)%[^\n]*/', '/\\\\(label|tag\*?)\s*\{[^{}]*\}/'], '', $tex));
		if ($source === '') return null;
		try {
			$parser = new self($source, $display);
			$content = $parser->row([]);
		} catch (\UnexpectedValueException $e) {
			return null;
		}
		return '<math xmlns="http://www.w3.org/1998/Math/MathML"' . ($display ? ' display="block"' : '') . '><semantics><mrow>' . $content . '</mrow>' .
			'<annotation encoding="application/x-tex">' . self::escape($tex) . '</annotation></semantics></math>';
	}

	private static function escape(string $text): string {
		return htmlspecialchars($text, ENT_XML1 | ENT_COMPAT, 'UTF-8');
	}

	private function fail(string $message): void {
		throw new \UnexpectedValueException($message);
	}

	private function skipSpaces(): void {
		while ($this->position < $this->length && ctype_space($this->tex[$this->position])) $this->position++;
	}

	/** Next token (a command with its backslash, or a character), without reading it; '' at the end */
	private function peek(): string {
		$this->skipSpaces();
		if ($this->position >= $this->length) return '';
		if ($this->tex[$this->position] === '\\') {
			if (preg_match('/\G\\\\([A-Za-z]+|.)/su', $this->tex, $matches, 0, $this->position)) return $matches[0];
			$this->fail('backslash at the end');
		}
		preg_match('/\G./su', $this->tex, $matches, 0, $this->position);
		if (!$matches) $this->fail('encoding');
		return $matches[0];
	}

	private function next(): string {
		$token = $this->peek();
		$this->position += strlen($token);
		return $token;
	}

	private function expect(string $token): void {
		if ($this->next() !== $token) $this->fail("$token expected");
	}

	/** Elements up to one of the $stops, which is not read. Without $stops, up to the end */
	private function row(array $stops): string {
		if (++$this->depth > self::MAX_DEPTH) $this->fail('too deep');
		$variant = $this->variant;
		$display = $this->display;
		$items = '';
		$infix = null;
		while (true) {
			$token = $this->peek();
			if ($token === '') {
				if ($stops) $this->fail(implode(' or ', $stops) . ' expected');
				break;
			}
			if (in_array($token, $stops, true)) break;
			if (in_array($token, ['\over', '\atop', '\choose'], true)) {
				if ($infix) $this->fail('two fractions');
				$this->next();
				$infix = [$token, $items];
				$items = '';
				continue;
			}
			$items .= $this->item();
		}
		$this->depth--;
		$this->variant = $variant;
		$this->display = $display;
		if ($infix) {
			[$type, $numerator] = $infix;
			$fraction = '<mfrac' . ($type === '\over' ? '' : ' linethickness="0"') . '><mrow>' . $numerator . '</mrow><mrow>' . $items . '</mrow></mfrac>';
			return $type === '\choose' ? $this->fenced('(', $fraction, ')') : $fraction;
		}
		return $items;
	}

	/** An atom with its scripts */
	private function item(): string {
		$start = $this->peek();
		[$base, $limits, $after] = in_array($start, ['^', '_', "'"], true) ? ['<mrow></mrow>', false, ''] : $this->atom();
		$sub = $sup = null;
		$primes = '';
		while (true) {
			$token = $this->peek();
			if ($token === '\limits' || $token === '\nolimits') {
				$this->next();
				$limits = $token === '\limits';
			} elseif ($token === "'" || $token === '’') {
				$this->next();
				$primes .= '′';
			} elseif ($token === '_') {
				if ($sub !== null) $this->fail('double subscript');
				$this->next();
				$sub = $this->argument(false);
			} elseif ($token === '^') {
				if ($sup !== null) $this->fail('double superscript');
				$this->next();
				$sup = $this->argument(false);
			} else {
				break;
			}
		}
		if ($primes !== '') $sup = '<mrow><mo>' . $primes . '</mo>' . ($sup ?? '') . '</mrow>';
		if ($sub === null && $sup === null) return $base . $after;
		$names = $limits ? ['munder', 'mover', 'munderover'] : ['msub', 'msup', 'msubsup'];
		$name = $sup === null ? $names[0] : ($sub === null ? $names[1] : $names[2]);
		return "<$name>" . $base . $sub . $sup . "</$name>" . $after;
	}

	/** Argument of a command or script, as one element */
	private function argument(?bool $display = null): string {
		$previous = $this->display;
		if ($display !== null) $this->display = $display;
		$token = $this->peek();
		if ($token === '' || in_array($token, ['}', '&', '^', '_', '\\\\', '\right', '\end'], true)) $this->fail('argument expected');
		if ($token === '{') {
			$this->next();
			$result = '<mrow>' . $this->row(['}']) . '</mrow>';
			$this->next();
		} elseif (ctype_digit($token)) {
			// x^12 is x^{1}2
			$this->next();
			$result = '<mn' . $this->variantAttribute() . '>' . $token . '</mn>';
		} else {
			[$result, , $after] = $this->atom();
			if ($after !== '') $result = '<mrow>' . $result . '</mrow>';
		}
		$this->display = $previous;
		return $result;
	}

	/** Text between braces, as it is written */
	private function rawArgument(): string {
		$this->skipSpaces();
		if (!preg_match('/\G\{((?:[^{}\\\\]|\\\\.|\{(?1)\})*)\}/su', $this->tex, $matches, 0, $this->position)) $this->fail('text expected');
		$this->position += strlen($matches[0]);
		return $matches[1];
	}

	private function optionalArgument(): ?string {
		if ($this->peek() !== '[') return null;
		$this->next();
		$content = $this->row([']']);
		$this->next();
		return '<mrow>' . $content . '</mrow>';
	}

	private function variantAttribute(): string {
		return $this->variant ? ' mathvariant="' . $this->variant . '"' : '';
	}

	/**
	 * @return array{0: string, 1: bool, 2: string} element, whether its scripts go above and below, and what follows its scripts
	 */
	private function atom(): array {
		$token = $this->next();
		if ($token === '{') {
			$content = $this->row(['}']);
			$this->next();
			return ['<mrow>' . $content . '</mrow>', false, ''];
		}
		if (ctype_digit($token) || ($token === '.' && preg_match('/\G\d/', $this->tex, $m, 0, $this->position))) {
			// 3.14, 3{,}14
			preg_match('/\G\d*(?:(?:\.|\{,\})\d+)*/', $this->tex, $matches, 0, $this->position);
			$this->position += strlen($matches[0]);
			return ['<mn' . $this->variantAttribute() . '>' . str_replace('{,}', ',', $token . $matches[0]) . '</mn>', false, ''];
		}
		if ($token[0] === '\\') return $this->command(substr($token, 1));
		if (preg_match('/^\p{L}$/u', $token)) {
			if ($this->variant === 'normal' || $this->variant === 'bold') {
				// \mathrm{kg}: one word
				preg_match('/\G\p{L}*/u', $this->tex, $matches, 0, $this->position);
				$this->position += strlen($matches[0]);
				$token .= $matches[0];
			}
			return ['<mi' . $this->variantAttribute() . '>' . $token . '</mi>', false, ''];
		}
		if ($token === '~') return ['<mspace width="0.25em"/>', false, ''];
		if (in_array($token, ['}', '&', '#', '$', '^', '_'], true)) $this->fail("unexpected $token");
		if ($token === '-') $token = '−';
		if ($token === '*') $token = '∗';
		$fence = in_array($token, ['(', ')', '[', ']', '|'], true) ? ' stretchy="false"' : '';
		return ['<mo' . $fence . '>' . self::escape($token) . '</mo>', false, ''];
	}

	private function command(string $name): array {
		if (isset(self::LETTERS[$name])) return ['<mi' . $this->variantAttribute() . '>' . self::LETTERS[$name] . '</mi>', false, ''];
		if (isset(self::UPRIGHT[$name])) {
			$variant = in_array($this->variant, ['bold', 'bold-italic'], true) ? 'bold' : 'normal';
			return ['<mi mathvariant="' . $variant . '">' . self::escape(self::UPRIGHT[$name]) . '</mi>', false, ''];
		}
		if (isset(self::OPERATORS[$name])) {
			$fence = in_array(self::OPERATORS[$name], ['{', '}', '[', ']', '⟨', '⟩', '⌈', '⌉', '⌊', '⌋', '|', '‖'], true) ? ' stretchy="false"' : '';
			return ["<mo$fence>" . self::escape(self::OPERATORS[$name]) . '</mo>', false, ''];
		}
		if (isset(self::LARGE[$name])) return ['<mo largeop="' . ($this->display ? 'true' : 'false') . '" movablelimits="false">' . self::LARGE[$name] . '</mo>', $this->display, ''];
		if (isset(self::INTEGRALS[$name])) return ['<mo largeop="' . ($this->display ? 'true' : 'false') . '">' . self::INTEGRALS[$name] . '</mo>', false, ''];
		if (in_array($name, self::FUNCTIONS, true)) return ["<mi>$name</mi>", false, "<mo>\u{2061}</mo>"];
		if (isset(self::LIMIT_FUNCTIONS[$name])) return ['<mi>' . self::LIMIT_FUNCTIONS[$name] . '</mi>', $this->display, "<mo>\u{2061}</mo>"];
		if (isset(self::SPACES[$name])) return ['<mspace width="' . self::SPACES[$name] . 'em"/>', false, ''];
		if (in_array($name, self::IGNORED, true)) return ['', false, ''];
		if (isset(self::ACCENTS[$name])) {
			$wide = in_array($name, self::WIDE, true);
			return ['<mover accent="true">' . $this->argument() . '<mo stretchy="' . ($wide ? 'true' : 'false') . '">' . self::ACCENTS[$name] . '</mo></mover>', false, ''];
		}
		if (isset(self::VARIANTS[$name])) {
			$previous = $this->variant;
			$this->variant = self::VARIANTS[$name];
			// \bf, \rm: up to the end of the group, where row() restores the variant
			if (in_array($name, ['bf', 'rm', 'it'], true)) return ['', false, ''];
			$argument = $this->argument();
			$this->variant = $previous;
			return [$argument, false, ''];
		}
		if (in_array($name, self::TEXT, true)) {
			$text = strtr($this->rawArgument(), ['\\{' => '{', '\\}' => '}', '\\%' => '%', '\\&' => '&', '\\_' => '_', '\\#' => '#', '\\$' => '$', '\\ ' => ' ', '~' => "\u{A0}", '\\textbackslash ' => '\\']);
			if (preg_match('/\\\\[A-Za-z]|(?<!\\\\)\$/', $text)) $this->fail('command inside a text');
			$text = preg_replace('/^ | $/', "\u{A0}", preg_replace('/\s+/u', ' ', $text));
			$variant = ['textbf' => ' mathvariant="bold"', 'textit' => ' mathvariant="italic"', 'textsf' => ' mathvariant="sans-serif"', 'texttt' => ' mathvariant="monospace"'][$name] ?? '';
			return ["<mtext$variant>" . self::escape($text) . '</mtext>', false, ''];
		}

		switch ($name) {
			case '{': case '}':
				return ['<mo stretchy="false">' . $name . '</mo>', false, ''];
			case '|':
				return ['<mo stretchy="false">‖</mo>', false, ''];
			case '%': case '$': case '&': case '#': case '_':
				return ['<mi mathvariant="normal">' . self::escape($name) . '</mi>', false, ''];
			case '\\':
				// Line break out of an array
				$this->fail('line break');
			case 'frac': case 'cfrac': case 'dfrac': case 'tfrac':
				$inner = $name === 'dfrac' || $name === 'cfrac';
				$fraction = '<mfrac>' . $this->argument($name === 'cfrac') . $this->argument($name === 'cfrac') . '</mfrac>';
				if ($inner) $fraction = '<mstyle displaystyle="true" scriptlevel="0">' . $fraction . '</mstyle>';
				if ($name === 'tfrac') $fraction = '<mstyle displaystyle="false">' . $fraction . '</mstyle>';
				return [$fraction, false, ''];
			case 'binom': case 'dbinom': case 'tbinom':
				return [$this->fenced('(', '<mfrac linethickness="0">' . $this->argument(false) . $this->argument(false) . '</mfrac>', ')'), false, ''];
			case 'sqrt':
				$degree = $this->optionalArgument();
				$radicand = $this->argument();
				return [$degree === null ? "<msqrt>$radicand</msqrt>" : "<mroot>$radicand$degree</mroot>", false, ''];
			case 'left':
				return [$this->leftRight(), false, ''];
			case 'big': case 'bigl': case 'bigr': case 'bigm': case 'Big': case 'Bigl': case 'Bigr': case 'Bigm':
			case 'bigg': case 'biggl': case 'biggr': case 'biggm': case 'Bigg': case 'Biggl': case 'Biggr': case 'Biggm':
				$size = ['big' => 1.2, 'Big' => 1.8, 'bigg' => 2.4, 'Bigg' => 3][rtrim($name, 'lrm')];
				return ['<mo stretchy="true" minsize="' . $size . 'em" maxsize="' . $size . 'em">' . self::escape($this->delimiter()) . '</mo>', false, ''];
			case 'begin':
				return [$this->environment(), false, ''];
			case 'operatorname':
				$limits = false;
				if ($this->position < $this->length && $this->tex[$this->position] === '*') {
					$this->position++;
					$limits = $this->display;
				}
				$text = trim(strtr($this->rawArgument(), ['\\,' => ' ', '~' => ' ', '\\ ' => ' ']));
				if (strpos($text, '\\') !== false) $this->fail('command inside a name');
				return ['<mi mathvariant="normal">' . self::escape($text) . '</mi>', $limits, "<mo>\u{2061}</mo>"];
			case 'overset': case 'stackrel':
				$above = $this->argument(false);
				return ['<mover>' . $this->argument() . $above . '</mover>', false, ''];
			case 'underset':
				$below = $this->argument(false);
				return ['<munder>' . $this->argument() . $below . '</munder>', false, ''];
			case 'underbrace':
				return ['<munder>' . $this->argument() . '<mo stretchy="true">⏟</mo></munder>', true, ''];
			case 'overbrace':
				return ['<mover>' . $this->argument() . '<mo stretchy="true">⏞</mo></mover>', true, ''];
			case 'underline':
				return ['<munder>' . $this->argument() . '<mo stretchy="true">_</mo></munder>', false, ''];
			case 'xrightarrow': case 'xleftarrow':
				$below = $this->optionalArgument();
				$above = $this->argument(false);
				$arrow = '<mo stretchy="true">' . ($name === 'xrightarrow' ? '→' : '←') . '</mo>';
				return [$below === null ? "<mover>$arrow$above</mover>" : "<munderover>$arrow$below$above</munderover>", false, ''];
			case 'substack':
				$this->expect('{');
				$rows = $this->rows(['}']);
				$this->next();
				return [$this->table($rows, 'center', '0.1em'), false, ''];
			case 'boxed': case 'fbox':
				return ['<menclose notation="box">' . $this->argument() . '</menclose>', false, ''];
			case 'phantom':
				return ['<mphantom>' . $this->argument() . '</mphantom>', false, ''];
			case 'mathop': case 'mathrel': case 'mathbin': case 'mathord': case 'mathopen': case 'mathclose': case 'mathpunct': case 'mathinner':
				return [$this->argument(), $name === 'mathop' && $this->display, ''];
			case 'bmod':
				return ['<mo lspace="0.222em" rspace="0.222em">mod</mo>', false, ''];
			case 'pmod':
				return ['<mspace width="1em"/><mo stretchy="false">(</mo><mi>mod</mi><mspace width="0.333em"/>' . $this->argument() . '<mo stretchy="false">)</mo>', false, ''];
			case 'not':
				$next = $this->argument();
				if (preg_match('/^<mo[^>]*>(.+)<\/mo>$/u', $next, $matches) && isset(self::NEGATED[html_entity_decode($matches[1])])) return ['<mo>' . self::NEGATED[html_entity_decode($matches[1])] . '</mo>', false, ''];
				$this->fail('\not');
			case 'displaystyle': case 'textstyle':
				$this->display = $name === 'displaystyle';
				return ['', false, ''];
			case 'hspace':
				if (!preg_match('/^(-?[\d.]+)\s*em$/', trim($this->rawArgument()), $matches)) $this->fail('\hspace');
				return ['<mspace width="' . $matches[1] . 'em"/>', false, ''];
		}
		$this->fail("unknown command \\$name");
	}

	private function delimiter(): string {
		$token = $this->next();
		if ($token === '.') return '';
		if ($token === '\{' || $token === '\}') return $token[1];
		if ($token === '\|') return '‖';
		if ($token === '<') return '⟨';
		if ($token === '>') return '⟩';
		if ($token === '\backslash') return '\\';
		if (in_array($token, ['(', ')', '[', ']', '|', '/'], true)) return $token;
		if ($token !== '' && $token[0] === '\\' && in_array(self::OPERATORS[substr($token, 1)] ?? '', ['{', '}', '[', ']', '⟨', '⟩', '⌈', '⌉', '⌊', '⌋', '|', '‖', '↑', '↓', '↕'], true)) return self::OPERATORS[substr($token, 1)];
		$this->fail("delimiter expected, found $token");
	}

	private function leftRight(): string {
		$content = '';
		$open = $this->delimiter();
		while (true) {
			$content .= $this->row(['\right', '\middle']);
			if ($this->next() === '\right') break;
			$content .= '<mo stretchy="true">' . self::escape($this->delimiter()) . '</mo>';
		}
		return $this->fenced($open, $content, $this->delimiter());
	}

	private function fenced(string $open, string $content, string $close): string {
		$fence = fn ($char, $form) => $char === '' ? '' : '<mo fence="true" stretchy="true" form="' . $form . '">' . self::escape($char) . '</mo>';
		return '<mrow>' . $fence($open, 'prefix') . $content . $fence($close, 'postfix') . '</mrow>';
	}

	/** Rows of an array up to one of the $stops: [[cell, ...], ...] */
	private function rows(array $stops): array {
		$rows = [];
		$cells = [];
		while (true) {
			$cells[] = $this->row(array_merge(['&', '\\\\'], $stops));
			$token = $this->peek();
			if ($token === '&') {
				$this->next();
				continue;
			}
			$rows[] = $cells;
			$cells = [];
			if ($token !== '\\\\') break;
			$this->next();
			// \\[2mm]
			if (preg_match('/\G\s*\[\s*-?[\d.]+\s*[a-z]+\s*\]/', $this->tex, $matches, 0, $this->position)) $this->position += strlen($matches[0]);
		}
		// \\ after the last row
		if (count($rows) > 1 && end($rows) === ['']) array_pop($rows);
		return $rows;
	}

	private function table(array $rows, string $align, string $rowSpacing = '0.5em', string $columnSpacing = '1em', bool $display = false): string {
		$table = '<mtable columnalign="' . $align . '" rowspacing="' . $rowSpacing . '" columnspacing="' . $columnSpacing . '"' . ($display ? ' displaystyle="true"' : '') . '>';
		foreach ($rows as $row) {
			$table .= '<mtr>';
			foreach ($row as $cell) $table .= '<mtd>' . ($cell === '' ? '<mrow></mrow>' : '<mrow>' . $cell . '</mrow>') . '</mtd>';
			$table .= '</mtr>';
		}
		return $table . '</mtable>';
	}

	private function environment(): string {
		$name = $this->rawArgument();
		$base = rtrim($name, '*');
		$display = $this->display;
		$isAligned = in_array($base, ['aligned', 'align', 'split', 'eqnarray', 'alignedat', 'gathered', 'gather', 'multline'], true);
		if (!$isAligned && !isset(self::MATRICES[$base]) && !in_array($base, ['cases', 'dcases', 'rcases', 'array'], true)) $this->fail("unknown environment $name");

		$align = 'center';
		if ($base === 'array') {
			$columns = preg_replace('/[^lcr]/', '', $this->rawArgument());
			$align = implode(' ', array_map(fn ($c) => ['l' => 'left', 'c' => 'center', 'r' => 'right'][$c], str_split($columns ?: 'c')));
		} elseif ($base === 'alignedat') {
			$this->rawArgument();
		} elseif (preg_match('/\G\s*\[[tbc]\]/', $this->tex, $matches, 0, $this->position)) {
			$this->position += strlen($matches[0]);
		}

		$this->display = $isAligned || $base === 'dcases';
		$rows = $this->rows(['\end']);
		$this->next();
		if ($this->rawArgument() !== $name) $this->fail("end of $name expected");
		$this->display = $display;

		if ($isAligned) {
			// The operator after an alignment point has the same space as in one line: "a &= b"
			foreach ($rows as $i => $row) {
				foreach ($row as $j => $cell) if ($j % 2 && $cell !== '') $rows[$i][$j] = '<mrow></mrow>' . $cell;
			}
			$columns = max(array_map('count', $rows));
			$align = in_array($base, ['gathered', 'gather', 'multline'], true) ? 'center' : ($base === 'eqnarray' ? 'right center left' : implode(' ', array_map(fn ($i) => $i % 2 ? 'left' : 'right', range(0, $columns - 1))));
			return $this->table($rows, $align, '0.5em', $base === 'eqnarray' ? '0.278em' : '0em 2em', true);
		}
		if (in_array($base, ['cases', 'dcases', 'rcases'], true)) {
			$table = $this->table($rows, 'left', '0.3em', '1em', $base === 'dcases');
			return $base === 'rcases' ? $this->fenced('', $table, '}') : $this->fenced('{', $table, '');
		}
		[$open, $close] = self::MATRICES[$base] ?? ['', ''];
		$table = $this->table($rows, $align, $base === 'smallmatrix' ? '0.1em' : '0.4em', $base === 'smallmatrix' ? '0.333em' : '0.8em');
		return $open === '' ? $table : $this->fenced($open, $table, $close);
	}
}
