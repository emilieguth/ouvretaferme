<?php
namespace editor;

/**
 * Convert html got from a form to valid xml
 */
class XmlLib {

	/**
	 * Les attributs que l'écriture garde sur chaque élément, du nom posté par l'éditeur au nom enregistré (`?` :
	 * facultatif, NULL : même nom). Le filtre au rendu de `filterReador()` lit les mêmes listes : un attribut
	 * ajouté ici traverse aussi la lecture, sous la garde de sa valeur.
	 */
	const FIGURE_ATTRIBUTES = [
		'data-interactive' => 'interactive',
		'data-size?' => 'size',
		'data-after?' => 'after',
		'data-before?' => 'before'
	];

	const IMAGE_ATTRIBUTES = [
		'data-url' => 'url',
		'data-color' => 'color',
		'data-w' => 'width',
		'data-h' => 'height',
		'data-title?' => 'title',
		'data-link?' => 'link',
	];

	const IMAGE_XYZ_ATTRIBUTES = [
		'data-xyz' => 'xyz',
		'data-xyz-w' => 'xyz-width',
		'data-xyz-h' => 'xyz-height',
		'data-xyz-version' => 'xyz-version',
	];

	const VIDEO_ATTRIBUTES = [
		'data-source' => 'source',
		'data-url' => 'url',
		'data-w' => 'width',
		'data-h' => 'height',
	];

	const PARAGRAPH_ATTRIBUTES = [
		'style?' => NULL,
	];

	const TEXT_ATTRIBUTES = [
		'style?' => NULL,
	];

	const SPAN_ATTRIBUTES = [
		'style?' => NULL,
		'data-size?' => 'size',
		'data-highlight?' => 'highlight'
	];

	const LINK_ATTRIBUTES = [
		'href' => 'url',
		'style?' => NULL,
	];

	const LINK_ADMIN_ATTRIBUTES = [
		'data-button?' => 'button'
	];

	/**
	 * Les attributs que l'écriture pose elle-même, sans liste : la citation et la grille.
	 */
	const QUOTE_ATTRIBUTES = ['about' => NULL, 'border' => NULL];
	const GRID_ATTRIBUTES = ['columns' => NULL, 'border' => NULL];

	/**
	 * Le vocabulaire enregistré, élément par élément : les enfants qu'il admet et ses attributs. `main` est la racine,
	 * où un contenu sans enveloppe garde aussi ses éléments de texte.
	 */
	const READOR_TEXT = ['a', 'b', 'i', 'u', 's', 'span', 'br'];
	const READOR_BLOCK = ['p', 'header', 'ol', 'ul', 'figure'];

	/**
	 * Les éléments qui partent avec leur contenu : du texte brut que le navigateur ne lit pas comme du texte, ou un
	 * contenu embarqué. Tout autre élément inconnu se déballe, son texte restant à sa place.
	 */
	const READOR_DROPPED = ['script', 'style', 'template', 'noscript', 'noembed', 'noframes', 'xmp', 'plaintext', 'textarea', 'title', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'svg', 'math', 'select', 'option'];

	/**
	 * Les propriétés d'un `style` que la lecture garde, plus larges que celles que l'écriture pose : un contenu collé
	 * d'un traitement de texte garde sa taille, sa police, sa graisse, son fond, ses marges, son interligne, l'espacement
	 * de ses lettres et sa casse. Une propriété, ou une forme de sa valeur, n'y entre que si un contenu enregistré
	 * l'emploie, et jamais une propriété qui place ou dimensionne un élément : `position`, `z-index`, `display`, `top` ou
	 * `width` suffisent à couvrir la page d'une fausse fenêtre de connexion.
	 */
	const READOR_STYLE = ['font-size', 'font-family', 'font-weight', 'font-style', 'text-decoration', 'color', 'background-color', 'margin', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left', 'text-align', 'line-height', 'letter-spacing', 'text-transform'];

	/**
	 * Les propriétés de `READOR_STYLE` qui déplacent un contenu quand leur valeur est négative : une marge le fait passer
	 * par-dessus le menu du site, un espacement de lettres tire le texte hors de sa boîte. Une fonction de calcul rend un
	 * négatif sans l'écrire (`calc(1rem * sin(270deg))`), si bien que leur valeur n'est gardée que sous la forme d'une
	 * longueur positive écrite telle quelle, chaque motif décrivant toute la valeur.
	 */
	const READOR_SPACING = [
		'margin' => '/^((auto|0|'.self::READOR_NUMBER.'('.self::READOR_UNIT.'|%|vw|vh))\s*){1,4}(!important)?$/i',
		'margin-top' => '/^(auto|0|'.self::READOR_NUMBER.'('.self::READOR_UNIT.'|%|vw|vh))\s*(!important)?$/i',
		'margin-right' => '/^(auto|0|'.self::READOR_NUMBER.'('.self::READOR_UNIT.'|%|vw|vh))\s*(!important)?$/i',
		'margin-bottom' => '/^(auto|0|'.self::READOR_NUMBER.'('.self::READOR_UNIT.'|%|vw|vh))\s*(!important)?$/i',
		'margin-left' => '/^(auto|0|'.self::READOR_NUMBER.'('.self::READOR_UNIT.'|%|vw|vh))\s*(!important)?$/i',
		// Sans `!important`, `%`, `vw` ni `vh` : la liste ne garde d'une valeur que ce qu'un contenu collé emploie (READOR_STYLE)
		'letter-spacing' => '/^(normal|0|'.self::READOR_NUMBER.self::READOR_UNIT.')$/i',
	];

	/**
	 * Un nombre positif. La partie entière et la décimale ne se partagent jamais une suite de chiffres : un motif qui
	 * pourrait la découper de plusieurs façons les essaierait toutes avant d'échouer, en un temps qui croît comme le
	 * carré de la longueur, sur un contenu que le filtre tient pour hostile.
	 */
	const READOR_NUMBER = '([0-9]+(\.[0-9]+)?|\.[0-9]+)';

	/**
	 * Les unités absolues et celles du texte. Une marge admet en plus `%`, rapporté au bloc qui la contient, et `vw` ou
	 * `vh`, rapportés à la fenêtre.
	 */
	const READOR_UNIT = '(px|pt|pc|em|rem|ex|ch|cm|mm|in)';

	/**
	 * La plus grande taille de police gardée, par unité. Un interligne même réglé déborde de sa ligne d'une part de la
	 * taille de police, glyphes et fond compris, si bien que seule une taille bornée borne ce qui passe au-dessus du bloc.
	 * `em` et `%` n'y sont pas : rapportés au parent, ils se multiplient d'un élément imbriqué à l'autre, et une borne
	 * par déclaration ne borne plus le rendu. Les tailles nommées absolues restent, la plus grande sous la borne.
	 */
	const READOR_FONT_SIZE = ['px' => 64, 'pt' => 48, 'rem' => 4];

	const READOR_FONT_SIZE_NAMED = ['xx-small', 'x-small', 'small', 'medium', 'large', 'x-large', 'xx-large', 'xxx-large'];

	/**
	 * Current DomDocument handled
	 *
	 * @var DomDocument
	 */
	protected $dom;

	/**
	 * Conversion options
	 *
	 * @var array
	 */
	protected $options = [];

	/**
	 * La conversion d'une valeur postée vers un champ editor, et ses refus : le cast par défaut de
	 * `Element::build()` (`framework/core/Data.php`) l'appelle sans options, et un module dont l'éditeur
	 * prend ses propres options l'appelle depuis son `replaceCast`, pour refuser sous les mêmes noms.
	 * Rend le refus, NULL quand la valeur est acceptée :
	 * - `check` : la colonne ne convertit pas la valeur, une liste ou un objet ;
	 * - `html` : sous une clé d'API, un texte sans balise que la conversion ramènerait à NULL. Il serait
	 *   perdu sans rien dire à l'appelant, et une modification partielle effacerait le contenu en place.
	 *
	 * `$model` est celui de la colonne où le texte s'écrit, qui n'est pas toujours celui de l'élément.
	 * Un `replaceCast` lève le refus par `\FailException('<Module>::<propriété>.<refus>')` : un FALSE
	 * rendu serait nommé `.cast` par `build()`.
	 */
	public function castHtml(\ModuleModel $model, string $property, mixed &$value, \PropertyList $l, array $options = []): ?string {

		if($model->cast($property, $value) === FALSE) {
			return 'check';
		}

		$html = $value;
		$value = $this->fromHtml($html, $options);

		if(
			$l->origin === 'api' and
			$value === NULL and
			$html !== NULL and
			trim(strip_tags($html)) !== ''
		) {
			return 'html';
		}

		return NULL;

	}

	/**
	 * Convert output of the editor to a XML string
	 *
	 * @param string $value
	 * @param array $options
	 * @return string
	 */
	public function fromHtml(?string $value, array $options = []): ?string {

		if($value === NULL) {
			return NULL;
		}

		$this->options = $options + [
			'acceptFigure' => FALSE,
			'figureOnlyImage' => FALSE,
			'figureCaption' => FALSE,
			'draft' => FALSE
		];

		libxml_use_internal_errors(TRUE);

		$dom = new \DOMDocument();
		$dom->strictErrorChecking = FALSE;

		if(
			$value === '<p></p>' or
			$value === '<p><br></p>'
		) {
			$value = '';
		}

		// La valeur stockée porte toujours cette enveloppe, posée ici quand build() convertit un champ
		// editor : une entrée déjà enveloppée lève une notice de réparation, et une valeur écrite en base
		// sans passer par ici s'affiche tronquée ou vide, FormatterUi prenant son premier nœud pour racine.
		$dom->loadHtml(
			'<?xml version="1.0" encoding="UTF-8"?>'.'<main>'.$value.'</main>',
			LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOXMLDECL | LIBXML_NOBLANKS
		);

		$this->dom = $dom;

		if($dom->childNodes->length === 1) {
			return NULL;
		}

		libxml_clear_errors();

		$main = $dom->childNodes[1];

		if($main->childNodes === NULL) {
			return NULL;
		}

		// First, repair XML
		// Avoir <p>xxx</p>vvv<p>yyy</p> -> <p>xxx</p><p>vvv</p><p>yyy</p>
		if($this->options['draft'] === FALSE) {
			$this->repair($main);
		}

		\util\DomLib::noWhitespaceNode($main);

		for($i = 0; $i < $main->childNodes->length; $i++) {

			$node = $main->childNodes[$i];

			$i += $this->cleanNode($node);

		}

		if($main->childNodes->length === 0) {
			return NULL;
		}

		// Workaround to avoid XML declaration
		$value = $dom->saveXml($main);

		// Final cleanup
		$value = preg_replace('/<li>\s*(.*?)\s*<\/li>/si', '<li>\\1</li>', $value);
		$value = preg_replace('/<p>\s*(.*?)\s*<\/p>/si', '<p>\\1</p>', $value);

		return $value;
	}

	protected function cleanNode(\DOMNode $node): int {

		switch($node->nodeName) {

			case 'p' :
				return $this->cleanParagraphNode($node);

			case 'h2' :
			case 'h3' :
			case 'h4' :
				return $this->cleanHeaderNode($node);

			case 'ol' :
			case 'ul' :
				return $this->cleanListNode($node);

			case ($this->options['acceptFigure'] ? 'figure' : NULL) :
				return $this->cleanFigureNode($node);

			// Forbidden root node
			default :
				$node->parentNode->removeChild($node);
				return -1;

		}

	}

	/**
	 * Clean a <figure> node
	 *
	 * @param \DOMNode $node
	 */
	protected function cleanFigureNode(\DOMNode $node) : int {

		// Clean attributes from figure
		$figureAttributes = self::FIGURE_ATTRIBUTES;

		if($this->cleanNodeAttributes($node, $figureAttributes) === -1) {
			return -1;
		}

		$this->safeRenameNodeAttributes($node, $figureAttributes);

		\util\DomLib::noWhitespaceNode($node);

		// Remove hack span
		if(
			$node->lastChild and
			$node->lastChild->nodeName === 'span'
		) {
			$node->removeChild($node->lastChild);
		}

		$medias = 0;

		for($i = 0; $i < $node->childNodes->length; $i++) {

			$childNode = $node->childNodes[$i];

			if($this->cleanMediaNode($childNode) === -1) {
				$i--;
				continue;
			}

			if($childNode->nodeName === 'div') {
				$medias++;
			}

		}

		if(
			// Nothing in the figure
			$node->childNodes->length === 0 or
			// Only a caption in the figure
			($node->childNodes->length === 1 and $node->firstChild->nodeName === 'figcaption')
		) {
			$node->parentNode->removeChild($node);
			return -1;
		}

		if($node->getAttribute('before') === 'true') {

			if(
				$node->previousSibling === NULL or
				$node->previousSibling->nodeName !== 'p'
			) {
				$node->removeAttribute('before');
			}

		} else {
			$node->removeAttribute('before');
		}

		if($node->getAttribute('after') === 'true') {

			if(
				$node->nextSibling === NULL or
				$node->nextSibling->nodeName !== 'p'
			) {
				$node->removeAttribute('after');
			}

		} else {
			$node->removeAttribute('after');
		}

		if($node->getAttribute('interactive') === 'true') {

			if($node->hasAttribute('size')) {

				switch($node->getAttribute('size')) {

					// Left/right size are very special
					case 'left' :
					case 'right' :

						if(
							$medias > 1 or // Only 1 media
							$node->firstChild->nodeName === 'hr'
						) {
							$node->setAttribute('size', 'compressed');
						} else {

							// No captions for left size
							if($node->lastChild->nodeName === 'figcaption') {
								$node->removeChild($node->lastChild);
							}

						}

						break;

					case 'compressed' :
						break;

					default :
						$node->removeAttribute('size');
						break;


				}

			}

		} else {

			// Une valeur autre que true se rend non interactive : elle s'enregistre telle qu'elle se lit
			$node->setAttribute('interactive', 'false');
			$node->removeAttribute('size');

		}

		// Garde de défense : les attributs bornés ci-dessus n'y perdent rien, un attribut ajouté à FIGURE_ATTRIBUTES y passe
		$this->acceptStoredValues($node);

		return 0;

	}

	protected function cleanMediaNode(\DOMNode $node): int {

		\util\DomLib::noWhitespaceNode($node);

		switch($node->nodeName) {

			case 'figcaption' :
				if($this->options['figureOnlyImage'] and $this->options['figureCaption'] !== TRUE) {
					$node->parentNode->removeChild($node);
					return -1;
				} else {
					return $this->cleanFigcaptionNode($node);
				}

			case 'div' :

				$type = $node->getAttribute('data-type');

				if($this->options['figureOnlyImage']) {

					if($type === 'image') {
						return $this->cleanImageNode($node);
					} else {
						$node->parentNode->removeChild($node);
						return -1;
					}

				} else {

					switch($type) {

						case 'image' :
							return $this->cleanImageNode($node);

						case 'video' :
							return $this->cleanVideoNode($node);

						case 'hr' :
							return $this->cleanHrNode($node);

						case 'quote' :
							return $this->cleanQuoteNode($node);

						case 'grid' :
							return $this->cleanGridNode($node);

						default:
							$node->parentNode->removeChild($node);
							return -1;

					}

				}

			default :
				$node->parentNode->removeChild($node);
				return -1;
		}
	}

	protected function cleanFigcaptionNode(\DOMNode $node): int {

		if(
			$node->nextSibling or // Caption is not the last child of the figure
			$node->previousSibling === NULL or // Caption is the only child of the figure
			$node->previousSibling->nodeName === 'hr' // No caption for hrs
		) {

			$node->parentNode->removeChild($node);
			return -1;

		} else {

			// Clean caption
			$i = 0;

			while($i < $node->childNodes->length) {

				$childNode = $node->childNodes[$i];

				// Text nodes are OK
				if($childNode->nodeType === XML_TEXT_NODE) {

					$trimmedValue = str_replace(chr(0xC2).chr(0xA0), ' ', $childNode->nodeValue); // Convert nbsp
					$trimmedValue = trim($trimmedValue);

					if($trimmedValue === '') {
						$node->removeChild($childNode);
						$i--;
					}

				} else {

					if($this->cleanFigcaptionSubnode($childNode) === -1) {
						$i--;
					}

				}

				$i++;

			}

			if($node->childNodes->length > 0) {

				return $this->cleanNodeAttributes($node);

			} else {

				$node->parentNode->removeChild($node);
				return -1;

			}

		}


	}

	/* Clean figcaption subnodes : only allowed subnodes are kept */
	protected function cleanFigcaptionSubnode(\DOMNode $node): int {

		$node->parentNode->removeChild($node);
		return -1;

	}

	protected function cleanImageNode(\DOMNode $node): int {

		// L'adresse d'une image part en src, son lien en href : un schéma exécutable y devient du script
		if($this->isSafeSourceUrl($node->getAttribute('data-url')) === FALSE) {
			$node->parentNode->removeChild($node);
			return -1;
		}

		if($this->isSafeUrl($node->getAttribute('data-link')) === FALSE) {
			$node->removeAttribute('data-link');
		}

		$title = $node->getAttribute('data-title');

		if(
			$title and
			mb_strlen($title) > EditorSetting::MEDIA_TITLE_LIMIT
		) {
			$node->setAttribute('data-title', mb_substr($title, 0, EditorSetting::MEDIA_TITLE_LIMIT));
		}

		$attributes = self::IMAGE_ATTRIBUTES;

		if($this->isXyzNode($node)) {
			$attributes += self::IMAGE_XYZ_ATTRIBUTES;
		}

		return $this->createMediaNode($node, 'image', $attributes);

	}

	protected function isXyzNode(\DOMNode $node) {
		return $node->hasAttribute('data-xyz');
	}

	protected function cleanVideoNode(\DOMNode $node): int {

		// L'adresse part en src d'une <iframe> sur les sites publics : seul un hébergeur de la liste la fournit,
		// et l'adresse enregistrée est celle que le serveur recompose, jamais celle qui a été postée
		$url = EditorSetting::getVideoUrl($node->getAttribute('data-url'), $node->getAttribute('data-source'));

		if($url === NULL) {
			$node->parentNode->removeChild($node);
			return -1;
		}

		$node->setAttribute('data-url', $url);

		return $this->createMediaNode($node, 'video', self::VIDEO_ATTRIBUTES);
	}

	protected function cleanHrNode(\DOMNode $node): int {

		// Figure must have only 1 child
		if($node->parentNode->childNodes->length !== 1) {
			$node->parentNode->removeChild($node);
			return -1;
		}

		return $this->createMediaNode($node, 'hr');

	}

	/**
	 * Clean a <blockquote> node
	 *
	 * @param \DOMNode $node
	 */
	protected function cleanQuoteNode(\DOMNode $node): int {

		$nodeBlockquote = $this->getQuoteNode($node);

		if($nodeBlockquote === NULL) {
			return -1;
		}

		$newNode = $this->createQuote($nodeBlockquote);

		if($newNode->childNodes->length === 0) {

			$node->parentNode->removeChild($node);
			return -1;

		} else {

			$newNode->setAttribute('about', $node->getAttribute('data-about'));
			$newNode->setAttribute('border', $node->getAttribute('data-border'));

			$this->acceptStoredValues($newNode);

			$node->parentNode->replaceChild($newNode, $node);
			return 0;

		}

	}

	protected function createQuote(\DOMNode $node) : \DOMNode {

		$newNode = $this->dom->createElement('quote');

		// Only <p> as children for blockquote
		while($node->childNodes->length > 0) {

			if($this->cleanNode($node->firstChild) === 0) {
				$newNode->appendChild($node->firstChild);
			}

		}

		return $newNode;

	}

	protected function getQuoteNode(\DOMNode $node) {

		// Figure must have only 1 child
		if($node->parentNode->childNodes->length !== 1) {
			$node->parentNode->removeChild($node);
			return NULL;
		}

		// Node must have a div child
		// <div class="editor-quote">
		$nodeDiv = NULL;

		for($i = 0; $i < $node->childNodes->length; $i++) {

			$childNode = $node->childNodes[$i];

			if(
				$childNode->nodeName === 'div' and
				$childNode->getAttribute('class') === 'editor-quote'
			) {
				$nodeDiv = $childNode;
				break;
			}

		}

		if($nodeDiv === NULL) {
			$node->parentNode->removeChild($node);
			return NULL;
		}

		\util\DomLib::noWhitespaceNode($nodeDiv);

		// Div must have a blockquote child
		// <blockquote>
		if(
			$nodeDiv->childNodes->length !== 2 or
			$nodeDiv->lastChild->nodeName !== 'blockquote'
		) {
			$node->parentNode->removeChild($node);
			return NULL;
		}

		$nodeBlockquote = $nodeDiv->lastChild;

		return $nodeBlockquote;
	}

	/**
	 * Clean a grid node
	 *
	 * @param \DOMNode $node
	 */
	protected function cleanGridNode(\DOMNode $node): int {

		$cells = $this->getGridCells($node);

		if($cells === NULL) {
			return -1;
		}

		$newNode = $this->dom->createElement('grid');
		$newNode->setAttribute('border', $node->getAttribute('data-border'));

		// Only <p> as children for blockquote
		foreach($cells as $cell) {

			$newCell = $this->dom->createElement('cell');

			while($cell->childNodes->length > 0) {

				if($this->cleanNode($cell->firstChild) === 0) {
					$newCell->appendChild($cell->firstChild);
				}

			}

			$newNode->appendChild($newCell);

		}

		$newNode->setAttribute('columns', $node->firstChild->getAttribute('data-columns'));

		$this->acceptStoredValues($newNode);

		// Une grille se dessine toujours sur un nombre de colonnes
		if($newNode->hasAttribute('columns') === FALSE) {
			$newNode->setAttribute('columns', '1');
		}

		$node->parentNode->replaceChild($newNode, $node);

		return 0;


	}

	protected function getGridCells(\DOMNode $node): ?array {

		// Figure must have only 1 child
		if($node->parentNode->childNodes->length !== 1) {
			$node->parentNode->removeChild($node);
			return NULL;
		}

		// Node must have on child of class="editor-grid"
		if(
			$node->childNodes->length !== 1 or
			$node->firstChild->getAttribute('class') !== 'editor-grid'
		) {
			$node->parentNode->removeChild($node);
			return NULL;
		}

		$nodeGrid = $node->firstChild;
		\util\DomLib::noWhitespaceNode($nodeGrid);

		$cells = [];

		// Get cells
		for($i = 0; $i < $nodeGrid->childNodes->length; $i++) {

			$nodeCell = $nodeGrid->childNodes[$i];

			if(
				$nodeCell->nodeName === 'div' and
				$nodeCell->getAttribute('contenteditable') === 'true'
			) {
				$cells[] = $nodeCell;
			}

		}

		if($cells === []) {
			$node->parentNode->removeChild($node);
			return NULL;
		}

		return $cells;
	}

	/**
	 * Create a media node for a figure
	 *
	 * @param \DOMNode $node
	 * @param string $tagName video, hr, image
	 * @param array $attributes Attributes matching
	 */
	protected function createMediaNode(\DOMNode $node, string $tagName, array $attributes = []): int {

		// Attributes must be there
		if($this->cleanNodeAttributes($node, $attributes) === -1) {
			return -1;
		}

		$newNode = $this->dom->createElement($tagName);

		foreach($attributes as $from => $to) {

			$optional = str_ends_with($from, '?');

			if($optional) {
				$from = substr($from, 0, -1);
			}

			if($optional) {

				if($node->hasAttribute($from) and $node->getAttribute($from) !== '') {
					$newNode->setAttribute($to, $node->getAttribute($from));
				}

			} else {
				$newNode->setAttribute($to, $node->getAttribute($from));
			}

		}

		$node->parentNode->replaceChild($newNode, $node);

		if($this->acceptStoredValues($newNode) === FALSE) {
			$newNode->parentNode->removeChild($newNode);
			return -1;
		}

		return 0;
	}

	/**
	 * Une valeur que la lecture refuserait ne s'enregistre pas. L'éditeur relit le contenu enregistré sans le filtre du
	 * rendu, et concatène certaines de ces valeurs dans son HTML : chaque attribut d'une figure, d'un média, d'une
	 * citation et d'une grille passe donc ici par `isReadorValue()`, seule définition des valeurs admises. Comme au
	 * rendu, une valeur refusée part seule, et l'élément ne tombe que si sa lecture le refuserait aussi
	 * (`acceptReadorElement()`) : une image sans dimension, que le formateur ne sait pas placer.
	 *
	 * Le lien d'une image garde le contrôle d'`isSafeUrl()`, déjà passé : celui de son hôte vit au rendu
	 * (`isSafeReadorUrl()`).
	 */
	protected function acceptStoredValues(\DOMElement $node): bool {

		foreach(iterator_to_array($node->attributes) as $attribute) {

			if(
				$node->nodeName.'@'.$attribute->name !== 'image@link' and
				$this->isReadorValue($node, $attribute->name, $attribute->value) === FALSE
			) {
				$node->removeAttributeNode($attribute);
			}

		}

		return $this->acceptReadorElement($node);

	}

	/**
	 * Clean a <p> node
	 *
	 * @param \DOMNode $node
	 */
	protected function cleanParagraphNode(\DOMNode $node) {

		\util\DomLib::trimNode($node);

		$this->cleanStyleNode($node, ['text-align']);

		return $this->createParagraphElement($node, self::PARAGRAPH_ATTRIBUTES);

	}

	protected function createParagraphElement(\DOMNode $node, array $attributes): int {

		\util\DomLib::trimNode($node);
		$this->cleanChildTextNodes($node);

		$this->cleanNodeAttributes($node, $attributes);
		$this->safeRenameNodeAttributes($node, $attributes);

		return 0;

	}

	/**
	 * Clean a <ol> and <ul> node
	 *
	 * @param \DOMNode $node
	 */
	protected function cleanListNode(\DOMNode $node, int $depth = 0): int {

		\util\DomLib::trimNode($node);

		$this->nestListNodes($node);

		for($i = 0; $i < $node->childNodes->length; $i++) {

			$childNode = $node->childNodes[$i];

			if($childNode->nodeName !== 'li') {
				$node->removeChild($childNode);
				$i--;
			} else {
				\util\DomLib::trimNode($childNode);
				$this->cleanListItemNode($childNode, $depth);
			}

		}

		if($node->childNodes->length === 0) {
			$node->parentNode->removeChild($node);
			return -1;
		} else {
			$this->cleanNodeAttributes($node);
			return 0;
		}

	}

	/**
	 * Range dans l'item qui la précède une sous-liste posée directement dans la liste.
	 * C'est la forme que Chrome produit quand on sort d'une sous-liste par deux retours à la ligne
	 * (`<ul><li>un</li><ul>…</ul></ul>`), et le nettoyage, qui n'admet que des <li> dans une liste,
	 * la jetait avec son texte.
	 *
	 * @param \DOMNode $node Le <ul> ou le <ol> à ranger
	 */
	protected function nestListNodes(\DOMNode $node): void {

		$nodeItem = NULL;

		foreach(iterator_to_array($node->childNodes) as $childNode) {

			if($childNode->nodeName === 'li') {
				$nodeItem = $childNode;
			} else if(in_array($childNode->nodeName, ['ul', 'ol'])) {

				// Une sous-liste en tête de liste n'a pas d'item où se ranger, elle en reçoit un vide
				if($nodeItem === NULL) {
					$nodeItem = $node->ownerDocument->createElement('li');
					$node->insertBefore($nodeItem, $childNode);
				}

				$nodeItem->appendChild($childNode);

			}

		}

	}

	/**
	 * Clean a <li> node : du texte, plus une éventuelle sous-liste
	 *
	 * @param \DOMNode $node
	 * @param int $depth Profondeur du <ul>/<ol> qui porte cet item, 0 pour une liste de premier niveau
	 */
	protected function cleanListItemNode(\DOMNode $node, int $depth) {

		$this->cleanNodeAttributes($node);

		for($i = 0; $i < $node->childNodes->length; $i++) {

			$childNode = $node->childNodes[$i];

			if(in_array($childNode->nodeName, ['ul', 'ol'])) {

				// Au-delà de la profondeur autorisée, les items de la sous-liste
				// remontent dans la liste parente plutôt que d'être perdus
				if($depth + 1 >= EditorSetting::LIST_DEPTH_LIMIT) {
					$i += $this->unwrapListNode($node, $childNode);
				} else {
					$i += $this->cleanListNode($childNode, $depth + 1);
				}

			} else {
				$i += $this->cleanTextNode($childNode);
			}

		}

	}

	/**
	 * Remonte les items d'une sous-liste dans la liste parente, puis la supprime
	 *
	 * @param \DOMNode $nodeItem Le <li> qui porte la sous-liste
	 * @param \DOMNode $nodeList La sous-liste à dissoudre
	 */
	protected function unwrapListNode(\DOMNode $nodeItem, \DOMNode $nodeList): int {

		$nodeParent = $nodeItem->parentNode;
		$nodeReference = $nodeItem;

		while($nodeList->childNodes->length > 0) {

			$childNode = $nodeList->firstChild;

			if($childNode->nodeName === 'li') {

				// insertBefore(…, NULL) ajoute en fin de liste
				$nodeParent->insertBefore($childNode, $nodeReference->nextSibling);
				$nodeReference = $childNode;

			} else {
				$nodeList->removeChild($childNode);
			}

		}

		$nodeItem->removeChild($nodeList);

		return -1;

	}

	/**
	 * Keep only authorized tags in a text (<b>, <i>, <u>, <s>, <a>, <smiley>)
	 *
	 * @param string $node
	 */
	protected function cleanTextNode(\DOMNode $node) : int {

		switch($node->nodeType) {

			case XML_ELEMENT_NODE :

				$this->cleanChildTextNodes($node);
				$this->cleanStyleNode($node, ['color']);

				switch($node->nodeName) {

					// Clean attributes
					case 'b' :
					case 'i' :
					case 'u' :
					case 's' :
						return $this->cleanNodeAttributes($node, self::TEXT_ATTRIBUTES);

					case 'a' :
						return $this->cleanLinkNode($node);

					case 'span' :

						// Les navigateurs laissent des <span> vides derrière eux à chaque
						// édition : sans élagage ils s'empilent d'une sauvegarde à l'autre
						if($node->childNodes->length === 0) {
							return \util\DomLib::removeNode($node);
						}

						// Seuls le style, déjà filtré par cleanStyleNode() juste au-dessus, et les deux
						// attributs fermés sont conservés : sinon un onclick collé traverse jusqu'au site public
						$attributes = self::SPAN_ATTRIBUTES;

						$this->cleanNodeAttributes($node, $attributes);
						$this->cleanSpanValues($node);
						$this->safeRenameNodeAttributes($node, $attributes);

						return 0;

					case 'br' :
						return $this->cleanNodeAttributes($node);

					default :
						return \util\DomLib::removeNode($node);

				}

			case XML_TEXT_NODE :

				$newValue = str_replace(["\n", "\t", chr(194).chr(160), "\r"], [' ', ' ', ' ', ''], $node->nodeValue);
				$newValue = preg_replace('/[ 	]{2,}/', ' ', $newValue); // Replace double spaces and tabs
				$newValue = preg_replace('/ ([\?\!\.\:\;])/', chr(194).chr(160).'\\1', $newValue);

				$node->nodeValue = $newValue;

				return 0;

			default : // CDATA ...
				return \util\DomLib::removeNode($node);

		}


	}

	protected function cleanSpanValues(\DOMElement $node): void {

		if(
			$node->hasAttribute('data-size') and
			(
				in_array($node->getAttribute('data-size'), EditorSetting::TEXT_SIZE, TRUE) === FALSE or
				$this->isInHeader($node)
			)
		) {
			$node->removeAttribute('data-size');
		}

		if(
			$node->hasAttribute('data-highlight') and
			$node->getAttribute('data-highlight') !== 'true'
		) {
			$node->removeAttribute('data-highlight');
		}

	}

	protected function isInHeader(\DOMNode $node): bool {

		for($parent = $node->parentNode; $parent !== NULL; $parent = $parent->parentNode) {

			if($parent->nodeName === 'header') {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Keep only authorized tags in a header (<smiley>)
	 *
	 * @param string $node
	 */
	protected function cleanHeaderNode(\DOMNode $node) : int {

		if($node->nodeType !== XML_ELEMENT_NODE) {
			return 0;
		}

		switch($node->nodeName) {

			case 'h2' :
				$size = '0';
				break;

			case 'h3' :
				$size = '1';
				break;

			case 'h4' :
				$size = '2';
				break;

		}

		// renameNode() remplace $node dans l'arbre et transfère ses enfants :
		// le nettoyage doit porter sur $newNode, $node étant désormais détaché et vide
		$newNode = \util\DomLib::renameNode($this->dom, $node, 'header');

		$return = $this->cleanParagraphNode($newNode);

		// Après cleanParagraphNode(), qui ne laisse que les attributs autorisés
		$newNode->setAttribute('size', $size);

		return $return;

	}

	/**
	 * Clean a link node
	 *
	 * @param \DOMNode $node
	 */
	protected function cleanLinkNode(\DOMNode $node) : int {

		// Un href dans un schéma exécutable devient du script sur le site public :
		// on déroule le <a> en conservant son texte
		if($this->isSafeUrl($node->getAttribute('href')) === FALSE) {
			return \util\DomLib::removeNode($node);
		}

		$attributesLink = self::LINK_ATTRIBUTES;

		if(\user\ConnectionLib::isSuper()) {
			$attributesLink += self::LINK_ADMIN_ATTRIBUTES;
		}

		if($this->cleanNodeAttributes($node, $attributesLink) === -1) {
			return -1;
		}

		$this->safeRenameNodeAttributes($node, $attributesLink);

		return 0;

	}

	/**
	 * Une URL de lien est-elle dans un schéma inoffensif ?
	 *
	 * Liste noire volontaire plutôt que liste blanche : les URL relatives, les ancres,
	 * mailto:, tel:... doivent continuer à passer
	 *
	 * @param string $url
	 */
	public function isSafeUrl(string $url): bool {

		// Neutralise les tentatives d'obfuscation (espaces, tabulations, \0)
		$normalized = preg_replace('/[\s\x00-\x1F\x7F]/', '', $url);

		// Pas de schéma : URL relative, ancre... rien à filtrer
		if(preg_match('/^([a-z0-9.+-]+):/i', $normalized, $matches) === 0) {
			return TRUE;
		}

		return (in_array(mb_strtolower($matches[1]), ['javascript', 'vbscript', 'data']) === FALSE);

	}

	/**
	 * Une URL de lien rendue par le filtre au rendu : le schéma d'`isSafeUrl()`, et un hôte qui n'en cache pas un autre.
	 *
	 * Un hôte s'écrit en lettres, accentuées comprises, chiffres, points, tirets et tirets bas, port compris : un
	 * « %2e » ou un « 。 » s'y lit comme un point, et l'adresse commencerait par un hôte pour en désigner un autre. Un
	 * « @ » ferait de même, l'hôte annoncé devenant un nom d'utilisateur. Le contrôle vit au rendu et non à
	 * l'écriture : il garde l'origine d'un hôte déclaré par `\Lime::setSessionHosts()`, seul à lire ce filtre.
	 *
	 * L'hôte se cherche où le navigateur le lit : une barre inverse y vaut une barre, et derrière un schéma http(s),
	 * ftp ou ws(s), l'hôte suit autant de barres qu'il y en a, ou aucune quand le schéma n'est pas celui de la page.
	 */
	protected function isSafeReadorUrl(string $url): bool {

		$normalized = str_replace('\\', '/', preg_replace('/[\s\x00-\x1F\x7F]/', '', $url));

		if(
			preg_match('#^(?:(?:https?|ftp|wss?):/*|(?:[a-z0-9.+-]+:)?//)([^/?\#]*)#i', $normalized, $matches) === 1 and
			preg_match('/^[\p{L}\p{N}._-]+(:[0-9]+)?$/u', $matches[1]) !== 1
		) {
			return FALSE;
		}

		return $this->isSafeUrl($url);

	}

	/**
	 * Une URL chargée par le navigateur, sans geste du lecteur, est-elle dans un schéma inoffensif ?
	 *
	 * Liste blanche, contrairement à isSafeUrl() : une image et une vidéo n'arrivent que du web, et
	 * la valeur part en src d'une <img> ou d'une <iframe>, où aucun autre schéma n'a de sens.
	 *
	 * @param string $url
	 */
	protected function isSafeSourceUrl(string $url): bool {

		// Neutralise les tentatives d'obfuscation (espaces, tabulations, \0)
		$normalized = preg_replace('/[\s\x00-\x1F\x7F]/', '', $url);

		return (preg_match('#^https?://#i', $normalized) === 1);

	}

	/**
	 * Clean a span node
	 *
	 * @param \DOMNode $node
	 */
	protected function cleanStyleNode(\DOMNode $node, array $allowed = []): bool {

		if($node->hasAttribute('style') === FALSE) {
			return FALSE;
		}

		$style = $node->getAttribute('style');
		$matches = [];

		$cleanedStyle = '';

		if(
			in_array('color', $allowed) and
			preg_match('/(^|\s|\;)color\s*:\s*(rgb\([0-9]{1,3}\s*,\s*[0-9]{1,3}\s*,\s*[0-9]{1,3}\)|[a-z]+|\#[0-9a-f]{6})($|\s|\;)/si', $style, $matches) === 1 and
			$matches[2] !== 'inherit'
		) {
			$cleanedStyle .= 'color: '.$matches[2].';';
		}

		if(
			in_array('text-align', $allowed) and
			preg_match('/(^|\s|\;)text-align\s*:\s*(left|center|right|justify)($|\s|\;)/si', $style, $matches) === 1 and
			$matches[2] !== 'inherit'
		) {
			$cleanedStyle .= 'text-align: '.$matches[2].';';
		}

		if($cleanedStyle === '') {
			$node->removeAttribute('style');
			return FALSE;
		} else {
			$node->setAttribute('style', $cleanedStyle);
			return TRUE;
		}

	}

	/**
	 * Same as cleanNodes() about text
	 *
	 * @param \DOMNode $node
	 */
	protected function cleanChildTextNodes(\DOMNode $node) {

		for($i = 0; $i < $node->childNodes->length; $i++) {

			$childNode = $node->childNodes[$i];

			$i += $this->cleanTextNode($childNode);

		}

	}

	/**
	 * Removed unauthorized attributes from a node
	 *
	 * @param \DOMNode $node
	 * @param array $attributes List of authorized attributes
	 * @return string
	 */
	protected function cleanNodeAttributes(\DOMNode $node, array $attributes = []): int {

		return \util\DomLib::cleanNodeAttributes($node, $attributes);

	}

	/**
	 * Rename attributes of a node
	 *
	 * @param  \DOMNode $node
	 * @param  array    $attributes
	 */
	protected function safeRenameNodeAttributes(\DOMNode $node, array $attributes) {

		return \util\DomLib::safeRenameNodeAttributes($node, $attributes);

	}

	/**
	 * Le filtre au rendu d'un contenu enregistré, avant sa lecture par `ReadorFormatterUi`.
	 *
	 * L'écriture nettoie ce qu'elle reçoit, mais un contenu peut arriver en base par un autre chemin (reprise, import,
	 * version ancienne de l'éditeur), et il est rendu sur des pages dont l'origine porte les comptes : il ne doit y
	 * laisser rien qui exécute, navigue ou poste. Le vocabulaire est celui que l'écriture produit, éléments, attributs et
	 * valeurs ; ce qui en sort se déballe ou tombe. Il passe avant la conversion, et donc avant la coupe des figures,
	 * dont le formateur sérialise les médias en dehors de son propre parcours.
	 */
	public static function filterReador(\DOMDocument $dom): void {

		$main = $dom->documentElement;

		if($main === NULL) {
			return;
		}

		// Le formateur rend les enfants de la racine en retirant `<main>` et `</main>` de la sortie : une autre racine
		// sortirait en partie, ses attributs compris
		if($main->nodeName !== 'main') {
			$main = \util\DomLib::renameNode($dom, $main, 'main');
		}

		$filter = new XmlLib();

		$filter->cleanReadorAttributes($main);
		$filter->filterReadorChildren($main);

	}

	/**
	 * Les enfants qu'un élément enregistré admet.
	 */
	protected function getReadorChildren(string $element): array {

		return match($element) {
			'main' => array_merge(self::READOR_BLOCK, self::READOR_TEXT),
			'p', 'header', 'figcaption', 'a', 'b', 'i', 'u', 's', 'span' => self::READOR_TEXT,
			'li' => array_merge(self::READOR_TEXT, ['ul', 'ol']),
			'ul', 'ol' => ['li'],
			'figure' => ['figcaption', 'image', 'video', 'hr', 'quote', 'grid'],
			'quote', 'cell' => self::READOR_BLOCK,
			'grid' => ['cell'],
			'image', 'video', 'hr', 'br' => []
		};

	}

	/**
	 * Les attributs qu'un élément enregistré admet, sous leur nom enregistré.
	 */
	protected function getReadorAttributes(string $element): array {

		$attributes = match($element) {
			'p', 'header' => self::PARAGRAPH_ATTRIBUTES + ['size' => NULL],
			'b', 'i', 'u', 's' => self::TEXT_ATTRIBUTES,
			'span' => self::SPAN_ATTRIBUTES,
			'a' => self::LINK_ATTRIBUTES + self::LINK_ADMIN_ATTRIBUTES,
			'figure' => self::FIGURE_ATTRIBUTES,
			'image' => self::IMAGE_ATTRIBUTES + self::IMAGE_XYZ_ATTRIBUTES,
			'video' => self::VIDEO_ATTRIBUTES,
			'quote' => self::QUOTE_ATTRIBUTES,
			'grid' => self::GRID_ATTRIBUTES,
			'main', 'figcaption', 'li', 'ul', 'ol', 'cell', 'hr', 'br' => []
		};

		$names = [];

		foreach($attributes as $from => $to) {
			$names[] = $to ?? rtrim($from, '?');
		}

		// Un `<p>` ne porte pas de taille, seul le titre en a une
		if($element === 'p') {
			$names = array_diff($names, ['size']);
		}

		return $names;

	}

	protected function filterReadorChildren(\DOMElement $node): void {

		$allowed = $this->getReadorChildren($node->nodeName);

		$childNode = $node->firstChild;

		while($childNode !== NULL) {

			$nextNode = $childNode->nextSibling;

			switch($childNode->nodeType) {

				case XML_ELEMENT_NODE :

					$name = mb_strtolower($childNode->localName ?? $childNode->nodeName);

					if(in_array($name, self::READOR_DROPPED, TRUE)) {
						$node->removeChild($childNode);
					} else if(
						$childNode->namespaceURI === NULL and
						in_array($childNode->nodeName, $allowed, TRUE) and
						$this->acceptReadorElement($childNode)
					) {
						$this->filterReadorElement($childNode);
					} else {

						// Déballé : ses enfants prennent sa place et passent le même filtre que leurs nouveaux voisins
						$nextNode = $childNode->firstChild ?? $nextNode;
						\util\DomLib::removeNode($childNode);

					}

					break;

				case XML_TEXT_NODE :

					// Un conteneur de médias ou d'items n'a pas de texte à lui
					if(in_array($node->nodeName, ['ul', 'ol', 'figure', 'grid', 'image', 'video', 'hr', 'br'], TRUE)) {
						$node->removeChild($childNode);
					}

					break;

				case XML_CDATA_SECTION_NODE :

					// La sortie HTML recopie une section CDATA sans l'échapper : son texte redevient du texte, filtré au
					// tour suivant comme les autres
					$nextNode = $node->ownerDocument->createTextNode($childNode->nodeValue);
					$node->replaceChild($nextNode, $childNode);

					break;

				default :
					$node->removeChild($childNode);
					break;

			}

			$childNode = $nextNode;

		}

	}

	/**
	 * Un élément du vocabulaire que sa lecture ne peut pas rendre : un lien sans adresse sûre, qui garde son texte comme
	 * à l'écriture, et une image dont le formateur ne calcule pas l'orientation ou dont il chargerait l'adresse.
	 */
	protected function acceptReadorElement(\DOMElement $node): bool {

		switch($node->nodeName) {

			case 'a' :

				// Un contenu ancien porte encore l'adresse en `href`, que le formateur aurait rendue telle quelle
				$url = $node->hasAttribute('url') ? $node->getAttribute('url') : $node->getAttribute('href');

				return $this->isSafeReadorUrl($url);

			case 'image' :
				return (
					$this->isReadorInteger($node->getAttribute('width'), 1) and
					$this->isReadorInteger($node->getAttribute('height'), 1) and
					(
						$node->hasAttribute('xyz') or
						$this->isSafeSourceUrl($node->getAttribute('url'))
					)
				);

			default :
				return TRUE;

		}

	}

	protected function filterReadorElement(\DOMElement $node): void {

		if(
			$node->nodeName === 'a' and
			$node->hasAttribute('url') === FALSE and
			$node->hasAttribute('href')
		) {
			$node->setAttribute('url', $node->getAttribute('href'));
		}

		$this->cleanReadorAttributes($node);

		// Le formateur ne rend un titre que d'une de ses trois tailles
		if(
			$node->nodeName === 'header' and
			$node->hasAttribute('size') === FALSE
		) {
			$node = \util\DomLib::renameNode($node->ownerDocument, $node, 'p');
		}

		$this->filterReadorChildren($node);

		// Le formateur lit le premier enfant d'une légende
		if(
			$node->nodeName === 'figcaption' and
			$node->firstChild === NULL
		) {
			$node->parentNode->removeChild($node);
		}

	}

	/**
	 * Les attributs hors du vocabulaire tombent, et ceux du vocabulaire gardent leur valeur si elle est de celles que
	 * l'écriture pose.
	 */
	protected function cleanReadorAttributes(\DOMElement $node): void {

		$allowed = $this->getReadorAttributes($node->nodeName);

		foreach(iterator_to_array($node->attributes) as $attribute) {

			if(
				$attribute->namespaceURI !== NULL or
				in_array($attribute->name, $allowed, TRUE) === FALSE or
				$this->isReadorValue($node, $attribute->name, $attribute->value) === FALSE
			) {
				$node->removeAttributeNode($attribute);
			}

		}

		if($node->hasAttribute('style')) {
			$this->cleanReadorStyleNode($node);
		}

	}

	/**
	 * Un `style` ne garde que les déclarations dont la propriété est dans `READOR_STYLE`, réécrites une à une. Une
	 * valeur qui charge une ressource, évalue une expression ou cache un caractère derrière un échappement ou un
	 * commentaire tombe avec sa déclaration : la propriété seule ne dit pas ce que le navigateur en fera.
	 */
	protected function cleanReadorStyleNode(\DOMElement $node): void {

		$declarations = [];

		foreach(explode(';', $node->getAttribute('style')) as $declaration) {

			if(str_contains($declaration, ':') === FALSE) {
				continue;
			}

			[$property, $value] = explode(':', $declaration, 2);

			$property = mb_strtolower(trim($property));
			$value = trim($value);
			$lower = mb_strtolower($value);

			if(
				$value === '' or
				in_array($property, self::READOR_STYLE, TRUE) === FALSE or
				str_contains($lower, 'url(') or
				str_contains($lower, 'expression') or
				str_contains($lower, '@import') or
				str_contains($value, '\\') or
				str_contains($value, '/*') or
				(isset(self::READOR_SPACING[$property]) and preg_match(self::READOR_SPACING[$property], $value) !== 1) or
				($property === 'font-size' and $this->isReadorFontSize($value) === FALSE) or
				($property === 'line-height' and $this->isReadorLineHeight($value) === FALSE)
			) {
				continue;
			}

			$declarations[] = $property.': '.$value.';';

		}

		if($declarations === []) {
			$node->removeAttribute('style');
		} else {
			$node->setAttribute('style', implode(' ', $declarations));
		}

	}

	/**
	 * Une taille de police nommée, ou écrite en longueur positive sous la borne de son unité (`READOR_FONT_SIZE`).
	 * Au-delà, la déclaration tombe plutôt que d'être ramenée à la borne : la lecture garde ou retire, elle ne réécrit
	 * pas.
	 */
	protected function isReadorFontSize(string $value): bool {

		if(in_array(strtolower($value), self::READOR_FONT_SIZE_NAMED, TRUE)) {
			return TRUE;
		}

		if(preg_match('/^'.self::READOR_NUMBER.'('.implode('|', array_keys(self::READOR_FONT_SIZE)).')$/i', $value, $match) !== 1) {
			return FALSE;
		}

		return ((float)$match[1] <= self::READOR_FONT_SIZE[strtolower(end($match))]);

	}

	/**
	 * Un interligne écrit en nombre sans unité, au moins 1, ou `normal`, que le navigateur règle d'après la police : la
	 * ligne est alors au moins aussi haute que sa police, et ce qui en déborde encore reste une part de la taille de
	 * police, que `READOR_FONT_SIZE` borne. Plus bas, ou fixé en longueur, il laisse les glyphes et leur fond déborder
	 * au-dessus du bloc, jusque sur le menu du site.
	 */
	protected function isReadorLineHeight(string $value): bool {

		if(strtolower($value) === 'normal') {
			return TRUE;
		}

		return (
			preg_match('/^'.self::READOR_NUMBER.'$/', $value) === 1 and
			(float)$value >= 1
		);

	}

	protected function isReadorValue(\DOMElement $node, string $attribute, string $value): bool {

		return match($node->nodeName.'@'.$attribute) {
			'a@url', 'image@link' => $this->isSafeReadorUrl($value),
			'image@url' => $this->isSafeSourceUrl($value),
			'image@title', 'video@url', 'p@style', 'header@style', 'b@style', 'i@style', 'u@style', 's@style', 'span@style', 'a@style' => TRUE,
			'image@color' => (preg_match('/^#[0-9a-f]{6}$/i', $value) === 1),
			'image@width', 'image@height', 'image@xyz-width', 'image@xyz-height', 'image@xyz-version', 'video@width', 'video@height' => $this->isReadorInteger($value, 0),
			'image@xyz' => $this->isMediaHash($value),
			'video@source' => array_key_exists($value, EditorSetting::VIDEO),
			'header@size' => in_array($value, ['0', '1', '2'], TRUE),
			'span@size' => in_array($value, EditorSetting::TEXT_SIZE, TRUE),
			'span@highlight', 'figure@before', 'figure@after', 'a@button' => ($value === 'true'),
			'figure@interactive' => in_array($value, ['true', 'false'], TRUE),
			'figure@size' => in_array($value, ['compressed', 'left', 'right'], TRUE),
			'quote@about' => array_key_exists($value, FormatterUi::getQuoteIcons()),
			'quote@border', 'grid@border' => in_array($value, EditorSetting::QUOTE_BORDER, TRUE),
			'grid@columns' => in_array($value, ['1', '2', '3', '4'], TRUE),
			// Un attribut que l'écriture ajoutera sans le dire ici ne passe qu'en jeton inerte
			default => (preg_match('/^[a-z0-9-]*$/i', $value) === 1)
		};

	}

	/**
	 * Le hash d'un média téléversé, sous la forme que le stockage lui donne : 19 caractères de `generateHash()` puis la
	 * lettre de son extension (`\media\MediaSetting::IMAGES_EXTENSIONS`), 20 en tout comme la colonne `hash`. Les
	 * adresses du média se composent de cette lettre (`MediaUi::getExtension()`), qui lève sur toute autre forme.
	 * L'éditeur lit le hash pour retrouver une image et le renvoie à `/editor/:configureMedia`.
	 */
	public function isMediaHash(string $value): bool {
		return (preg_match('/^[a-z0-9]{19}['.implode('', array_keys(\media\MediaSetting::IMAGES_EXTENSIONS)).']$/', $value) === 1);
	}

	protected function isReadorInteger(string $value, int $minimum): bool {
		return (preg_match('/^[0-9]{1,12}$/', $value) === 1 and (int)$value >= $minimum);
	}

	/**
	 * Convert plain text to a XML string
	 *
	 * @param string $value
	 *
	 * @return string
	 */
	public function prepareFromText(string $value): string {

		$lines = preg_split('/\n\r?/', $value);

		$h = '';

		foreach($lines as $line) {
			$h .= '<p>'.$line.'</p>';
		}

		return $h;

	}


	public function extractImages(string $value): array {

		libxml_use_internal_errors(TRUE);

		if(
			$value === '<p></p>' or
			$value === '<p><br></p>'
		) {
			return [];
		}
		$dom = new \DOMDocument();
		$dom->strictErrorChecking = FALSE;
		$dom->loadXml($value, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOBLANKS | LIBXML_NOXMLDECL);

		$main = $dom->childNodes[0];

		$tags = [];

		for($i = 0; $i < $main->childNodes->length; $i++) {

			$node = $main->childNodes[$i];

			if($node->nodeName !== 'figure') {
				continue;
			}

			for($j = 0; $j < $node->childNodes->length; $j++) {

				$mediaNode = $node->childNodes[$j];

				if($mediaNode->nodeName !== 'image') {
					continue;
				}

				if($mediaNode->hasAttribute('xyz') === FALSE) {
					continue;
				}

				$url = $mediaNode->getAttribute('url');

				// TODO OVH : ajouter une meilleure vérification ? Quid si on prend plusieurs containers ?
				if(preg_match('/\/photo\/([0-9]+\/)?([a-z0-9]+)\.(jpg|png|gif)/si', $url, $matches) === 0) {
					throw new \Exception('Invalid URL '.$url);
				}

				$hash = $matches[2];
				$extension = $matches[3];

				$tags[] = [
					'url' => $url,
					'hash' => $hash,
					'extension' => $extension,
				];

			}

		}

		return $tags;
	}

	protected function repair(\DOMNode $main) {

		$allowed = ['p', 'h2', 'h3', 'h4', 'ol', 'ul', 'figure'];

		$i = 0;
		$nodeFix = NULL;
		$fixed = NULL;

		while($i < $main->childNodes->length) {

			$node = $main->childNodes[$i];

			if(\util\DomLib::isWhitespace($node) or $node->nodeType !== XML_ELEMENT_NODE) {
				$i++;
				continue;
			}

			if(in_array($node->nodeName, $allowed) === FALSE) {

				if($fixed === NULL) {
					$fixed = $this->dom->saveXml($main);
				}

				if($nodeFix === NULL) {
					$nodeFix = $this->dom->createElement('p');
				}

				$nodeFix->appendChild($node);
				$main->removeChild($node);

				$i--;

			} else {

				if($nodeFix !== NULL) {

					$main->insertBefore($nodeFix, $node);
					$nodeFix = NULL;

				}

			}

			$i++;

		}

		if($nodeFix !== NULL) {
			$main->appendChild($nodeFix);
		}

		if($fixed and LIME_ENV === ENV_DEV) {
			trigger_error('Repair invalid XML ('.$fixed.') to ('.$this->dom->saveXml($main).')', E_USER_NOTICE);
		}

	}

}
?>
