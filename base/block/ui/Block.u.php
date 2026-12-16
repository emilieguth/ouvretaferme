<?php
namespace block;

/**
 * Les blocs d'un objet, lus puis édités sur leur rendu (direction A de la planche des blocs, édition
 * en place de la reprise du 30/09).
 *
 * La lecture pose les blocs dans une liste qui les espace de 1 rem (`block-list`, `read.css`), l'écart
 * de deux paragraphes : une leçon coupée en blocs se lit comme avant sa coupe. L'édition garde ce
 * rendu et cet écart, et y ajoute son chrome : un « + » dans l'écart au-dessus du premier bloc et
 * sous chacun, le nom du bloc au survol, le bloc ouvert avec sa barre et son formulaire, et le plan
 * de l'objet dans la colonne de droite.
 *
 * Chaque bloc vit dans une enveloppe `#block-<id>` que les réponses remplacent, déplacent ou
 * retirent une à une : un geste ne renvoie que le bloc qu'il touche, et le plan. Chaque bloc lu y
 * porte aussi son formulaire, dans un `<template>` que le script sort au clic : ouvrir un bloc ne
 * demande rien au serveur.
 */
class BlockUi {

	/**
	 * `$around` est ce que l'usage pose autour d'un bloc lu, à toute profondeur : il reçoit le bloc et
	 * son rendu de lecture, et rend ce qui prend sa place dans la liste, comme le lecteur d'étapes d'une
	 * leçon. Il ne sert qu'à la lecture (`render()`) : l'éditeur pose autour d'un bloc son enveloppe et
	 * son formulaire, et un parent composite enveloppe ses enfants par `$wrap` (`BlockTypeUi::render()`).
	 */
	public function __construct(
		protected ?\Closure $around = NULL
	) {
		$this->eBlockSectionRead = new Block();
	}

	/**
	 * La section des blocs que la lecture est en train de rendre, et si elle rend un bloc (`$reading`) :
	 * le type d'un conteneur rend ses blocs par un nouvel appel à `render()` sur la même lecture
	 * (`getTypeUi()`), qui les lit ainsi dans la section de leur conteneur. Un bloc hors section se lit
	 * dans une section vide, qui ne peut donc pas dire à elle seule si l'appel est imbriqué.
	 */
	private Block $eBlockSectionRead;

	private bool $reading = FALSE;

	/**
	 * L'éditeur rend aussi les blocs par leur type (`getItem()`, `getContainer()`) : ce qui n'a de sens
	 * qu'à la lecture, comme le lien d'un titre ancré (`BlockTypeUi::getAnchorTitle()`), le demande ici.
	 */
	public function isReading(): bool {
		return $this->reading;
	}

	/**
	 * La lecture, dans la liste qui espace les blocs et retire les marges basses des composants
	 * (`read.css`). Le chrome d'édition (feuille, script, Sortable) ne se charge qu'avec `getEditor()` :
	 * un lecteur n'en a pas l'usage. Un objet sans bloc à lire ne pose pas de liste vide, dont la marge
	 * basse s'ajouterait à ce qui suit.
	 *
	 * Une section porte ses blocs : sa tête, puis leur liste, dans un `section` qui porte la classe de son
	 * fond, carte, transparent ou à la couleur de l'en-tête (`read.css`), et une section sans rien dessous n'ouvre pas de liste vide.
	 * Ce qui la suit au premier niveau, un contenu, un conteneur ou une barre horizontale, se lit hors
	 * d'elle, à sa place. C'est la liste, que le moteur porte, qui pose une section : la lecture nomme donc
	 * son type. Les blocs vides ont déjà été écartés (`BlockLib::getReadable()`).
	 *
	 * Les captures d'une même section sont voisines dans l'agrandi (`data-zoom-neighbours`, zoom.js),
	 * et chaque bloc lu porte sa section (`eBlockSection`), dont la capture d'une étape prend le titre en
	 * libellé (`BlockTypeUi::getStepZoomAttributes()`). Sans aucune section, toutes les captures de la
	 * liste sont voisines. Avec des sections, une capture posée hors d'elles s'ouvre seule, sans
	 * voisines (décidé le 2026-11-19).
	 *
	 * Un conteneur (une sous-partie, un encadré, un volet) lit ses blocs par un nouvel appel, dont la liste
	 * garde la section et les voisines de ce qui le porte (`$eBlockSectionRead`).
	 */
	public function render(\Collection $cBlock): string {

		if($cBlock->empty()) {
			return '';
		}

		\Asset::css('block', 'read.css');

		$nested = $this->reading;
		$eBlockSection = $this->eBlockSectionRead;

		$sections = $cBlock->contains(fn(Block $eBlock) => $eBlock['type'] === BlockTypeLib::SECTION);

		$h = '<div class="block-list"'.(($nested or $sections) ? '' : ' data-zoom-neighbours').'>';

			foreach($cBlock as $eBlock) {

				if($eBlock['type'] !== BlockTypeLib::SECTION) {
					$h .= $this->renderBlock($eBlock, $eBlockSection);
					continue;
				}

				$read = $this->renderBlock($eBlock, $eBlock);

				$class = $this->getTypeUi($eBlock['type'])->getVariantClass($eBlock['type'], $eBlock['variant']);

				$h .= '<section class="block-section'.($class === '' ? '' : ' '.$class).'"'.($eBlock['anchor'] !== NULL ? ' id="section-'.encode($eBlock['anchor']).'"' : '').' data-zoom-neighbours>'.$read;

					if($eBlock['cBlock']->notEmpty()) {

						$h .= '<div class="block-list">';

							foreach($eBlock['cBlock'] as $eBlockChild) {
								$h .= $this->renderBlock($eBlockChild, $eBlock);
							}

						$h .= '</div>';

					}

				$h .= '</section>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un bloc lu, dans sa section (`eBlockSection`), qu'une Section porte pour elle-même. Un texte ancré
	 * se vise comme une section, par `#section-<anchor>` : l'id se pose sur sa propre balise, et non sur
	 * une enveloppe qui changerait l'espacement de la liste. L'usage reçoit le rendu par `$around` ;
	 * celui d'une Section n'en est que la tête, ses blocs passant ici un à un.
	 */
	private function renderBlock(Block $eBlock, Block $eBlockSection): string {

		$eBlock['eBlockSection'] = $eBlockSection;

		$attributes = ($eBlock['type'] === BlockTypeLib::TEXT and $eBlock['anchor'] !== NULL) ? ['id' => 'section-'.$eBlock['anchor']] : [];

		$eBlockSectionRead = $this->eBlockSectionRead;
		$reading = $this->reading;
		$this->eBlockSectionRead = $eBlockSection;
		$this->reading = TRUE;

		$read = $this->getTypeUi($eBlock['type'])->render($eBlock, $attributes);

		$this->eBlockSectionRead = $eBlockSectionRead;
		$this->reading = $reading;

		if($this->around === NULL) {
			return $read;
		}

		return ($this->around)($eBlock, $read);

	}

	/**
	 * `$below` est ce que l'usage pose sous les blocs, dans la même colonne (pour une leçon : ses
	 * fichiers, son quiz et sa barre). La colonne de droite colle au défilement de toute la colonne,
	 * pas des seuls blocs. `$choices` sont les entrées que l'objet propose au premier niveau, dans
	 * l'ordre de ses types, une par variante pour une forme fixée (`BlockLib::getChoices()`) : le choix
	 * du premier bloc, le « + » et le « / » les lisent là. `$cBlockNew` porte un bloc à écrire par entrée
	 * et un enfant par parent (`BlockLib::getNew()`), que ces trois gestes posent.
	 *
	 * Le choix du premier bloc est toujours dans la page, devant la liste, et masqué tant que l'objet
	 * porte un bloc : vider l'objet ou y écrire son premier bloc ne fait que basculer sa classe. Un
	 * « + » attend à côté (`data-block-beside`) : le script en pose une copie sous tout bloc à écrire de
	 * premier niveau (`BlockEditor.place()`), et une en tête de la liste d'un objet vide, qui n'en porte
	 * pas (`BlockEditor.placeFirst()`).
	 *
	 * La colonne de droite porte le plan, qu'elle perd sous 768 px.
	 *
	 * `$placeholders` sont les balises que l'usage propose à la frappe de `{{` (`getPlaceholders()`).
	 */
	public function getEditor(\Collection $cBlock, array $choices, \Collection $cBlockNew, string $owner, int $reference, string $below = '', array $placeholders = []): string {

		\Asset::css('block', 'read.css');
		\Asset::css('block', 'block.css');
		\Asset::js('block', 'block.js');
		\Asset::lib('util', 'Sortable-1.11.0.js');

		$h = '<div class="block-editor" data-owner="'.encode($owner).'" data-reference="'.$reference.'" onrender="BlockEditor.init(this)">';

			// L'éditeur ne pose ses libellés qu'une fois par requête, avec le premier champ rendu : ce
			// champ dort ici dans un `<template>`, dont aucun script ne court au chargement. Posés avant
			// la liste, ils valent pour tous les blocs.
			$h .= new \editor\EditorUi()->init(FALSE);

			foreach($cBlockNew as $eBlockNew) {
				$h .= $this->getNew($eBlockNew);
			}

			// Les entrées qu'un corps de conteneur admet sans que le premier niveau les propose (la Sous-section
			// d'une Section) entrent aussi au menu commun : le « + » de ce corps les garde (`BlockEditor.fillMenu()`).
			$choicesBody = [];

			foreach($cBlockNew as $eBlockNew) {

				if(
					$eBlockNew['inBody'] and
					array_key_exists($eBlockNew['choice'], $choices) === FALSE
				) {
					$choicesBody[$eBlockNew['choice']] = ['type' => $eBlockNew['type'], 'variant' => $eBlockNew['variant'], 'container' => $eBlockNew['container']];
				}

			}

			$h .= $this->getMenu($choices, $choicesBody);

			if($placeholders !== []) {
				$h .= $this->getPlaceholders($placeholders);
			}

			$h .= '<template data-block-beside>'.$this->getInsert($choices).'</template>';

			$h .= '<div class="block-main">';

				$h .= $this->getStart($choices, $cBlock);

				$h .= '<div id="block-list" class="block-list">';

					if($cBlock->notEmpty()) {
						$h .= $this->getList($cBlock);
					}

				$h .= '</div>';

				$h .= $below;

			$h .= '</div>';

			$h .= '<div class="block-aside">';
				$h .= $this->getPlan($cBlock, $owner, $reference);
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La liste des entrées de l'objet, rendue une fois dans la page : le « + » d'un objet à plusieurs
	 * entrées en remplit son menu à l'ouverture (`BlockEditor.fillMenu()`), et le « / » la sienne. Une
	 * entrée n'y est qu'un nom et une icône, et sa clé (`data-type`) : le formulaire qu'elle ouvre est dans
	 * le `<template data-block-new>` de la même clé.
	 */
	public function getMenu(array $choices, array $choicesBody = []): string {

		$h = '<template data-block-menu>';

			// Les conteneurs d'abord, puis les contenus, chaque groupe sous son titre ; un « + » qui n'en
			// admet qu'une partie retire les autres et les titres restés seuls (`BlockEditor.fillMenu()`).
			// Une entrée des seuls corps (`data-block-body-only`) n'est jamais au « / », qui coupe un texte de
			// premier niveau (`BlockSlash.open()`).
			foreach([TRUE => s("Conteneurs"), FALSE => s("Contenus")] as $container => $label) {

				$h .= '<div class="dropdown-subtitle" data-block-group>'.$label.'</div>';

				foreach([FALSE => $choices, TRUE => $choicesBody] as $body => $entries) {

					foreach($entries as $choice => ['type' => $type, 'variant' => $variant, 'container' => $isContainer]) {

						if($isContainer !== (bool)$container) {
							continue;
						}

						$typeUi = $this->getTypeUi($type);

						$h .= '<a class="dropdown-item" data-block-choice data-type="'.encode($choice).'"'.($body ? ' data-block-body-only' : '').'>'.\Asset::icon($typeUi->getIcon($type)).' '.$typeUi->getName($type, NULL, $variant).'</a>';

					}

				}

			}

		$h .= '</template>';

		return $h;

	}

	/**
	 * Les balises que l'usage propose à la frappe de `{{` (`BlockPlaceholder`), dans la liste du « / » :
	 * une entrée par balise, son icône et son libellé. Le moteur des blocs ne connaît pas leur forme :
	 * l'entrée insère `before`, puis la forme neutre ou le texte sélectionné, puis `after`, tels que
	 * l'usage les donne. Une entrée sans forme neutre ne reprend pas le texte sélectionné.
	 */
	public function getPlaceholders(array $placeholders): string {

		$h = '<template data-block-placeholder>';

			foreach($placeholders as ['label' => $label, 'icon' => $icon, 'before' => $before, 'neutral' => $neutral, 'after' => $after]) {

				$h .= '<a class="dropdown-item" data-placeholder-before="'.encode($before).'"'.(($neutral === NULL) ? '' : ' data-placeholder-neutral="'.encode($neutral).'"').' data-placeholder-after="'.encode($after).'">'.\Asset::icon($icon).' '.encode($label).'</a>';

			}

		$h .= '</template>';

		return $h;

	}

	/**
	 * Le choix du premier bloc d'un objet qui n'en a aucun : une tuile par entrée, avec ce que le type
	 * contient. Un clic pose le bloc à écrire de l'entrée dans la liste (`BlockEditor.start()`), et
	 * « Annuler » ramène ici (`BlockEditor.discard()`).
	 *
	 * Les tuiles vivent hors de `.block-list`, où `read.css` écarte deux `util-deck` voisins comme les
	 * volets d'un accordéon.
	 */
	public function getStart(array $choices, \Collection $cBlock): string {

		$h = '<div id="block-start"'.($cBlock->empty() ? '' : ' class="hide"').'>';

			$h .= \main\DesignUi::getTitle('h3', s("Premier bloc"));

			$h .= '<div class="util-cards util-cards-2">';

				foreach($choices as $choice => ['type' => $type, 'variant' => $variant, 'start' => $start]) {

					if($start === FALSE) {
						continue;
					}

					$typeUi = $this->getTypeUi($type);

					$h .= '<a class="util-deck" data-block-choice data-type="'.encode($choice).'">';
						$h .= \main\DesignUi::getDeckHeadVisual('<div class="util-icon">'.\Asset::icon($typeUi->getIcon($type)).'</div>', $typeUi->getName($type, NULL, $variant), $typeUi->getDescription($type, $variant));
					$h .= '</a>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le bloc à écrire qu'ajoutent le « + » et le choix du premier bloc, dans un `<template>` que le
	 * script pose juste après le bloc qui portait le « + » (`BlockEditor.insert()`) ou sous le « + » de
	 * tête d'une liste vide (`BlockEditor.start()`). Il n'a pas de brouillon : rien ne le rend de
	 * nouveau au rechargement, donc rien ne relirait sa clé. Il naît à son premier enregistrement, et
	 * son brouillon est alors celui de son id (`getItem()`). Son type est posté, et jugé par l'usage
	 * (`Block::type.allowed`). Le template porte la clé de son entrée (`BlockLib::getChoices()`), par
	 * laquelle le script le retrouve.
	 *
	 * Un enfant à écrire a la forme et la place que lui donne son parent (`data-block-parent`) : une
	 * étape dans la liste des étapes, un panneau d'onglet, une tuile de chiffre.
	 */
	public function getNew(Block $eBlock): string {

		$eBlock->expects(['choice', 'type', 'parentType']);

		$writable = $this->getWritable($eBlock);

		if($eBlock['parentType'] === NULL) {
			$h = '<template data-block-new="'.encode($eBlock['choice']).'">';
				$h .= '<div id="block-new"'.$this->getSectionMark($eBlock).'>'.$writable.'</div>';
			$h .= '</template>';
		} else if($eBlock['inBody']) {
			// Un bloc du corps d'un conteneur a la forme d'un bloc de premier niveau.
			$h = '<template data-block-new="'.encode($eBlock['choice']).'" data-block-parent="'.encode($eBlock['parentType']).'">';
				$h .= '<div id="block-new">'.$writable.'</div>';
			$h .= '</template>';
		} else {
			$h = '<template data-block-new="'.encode($eBlock['choice']).'" data-block-parent="'.encode($eBlock['parentType']).'">';
				$h .= $this->getTypeUi($eBlock['parentType'])->getUnit($eBlock['parentType'], $eBlock, $writable, TRUE);
			$h .= '</template>';
		}

		return $h;

	}

	/**
	 * Un bloc à écrire a la forme d'un bloc ouvert : sa barre porte son nom, et ni flèches, ni
	 * Dupliquer, ni Supprimer, ni « + », puisqu'il n'existe pas encore (`getTools()`). Son formulaire
	 * le crée au premier enregistrement, avec ce qui y est écrit.
	 *
	 * Le formulaire porte la clé de son entrée (`data-block-key`) : le script y reconnaît le bloc à écrire
	 * qu'un « + » demande de nouveau (`BlockEditor.insert()`), deux formes fixées d'un même type n'étant
	 * pas le même bloc. La variante d'une forme fixée part avec le type : sa barre n'a pas de menu qui
	 * l'écrive (`getVariantMenu()`), et la mise à jour ne la construit pas.
	 */
	private function getWritable(Block $eBlock): string {

		$eBlock->expects(['owner', 'reference', 'choice', 'type', 'variantFixed', 'parentType', 'editorOptions']);

		$this->skipEditorLabels();

		$form = new \util\FormUi();

		$h = '<div class="'.$this->getItemClass($eBlock).' block-item-selected">';

			$h .= $this->getTools($eBlock);

			$h .= $form->openAjax('/block/block:doCreate', ['class' => 'block-form', 'id' => $this->getFormId($eBlock), 'data-block-key' => $eBlock['choice']]);
				$h .= $form->hidden('owner', $eBlock['owner']);
				$h .= $form->hidden('reference', $eBlock['reference']);
				$h .= $form->hidden('draft', 1);
				$h .= $form->hidden('type', $eBlock['type']);

				if($eBlock['variantFixed']) {
					$h .= $form->hidden('variant', $eBlock['variant']);
				}

				$h .= $this->getTypeUi($eBlock['type'])->getEditable($eBlock, $form, NULL);
			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les blocs de la liste, tous lus : un bloc ne s'ouvre que dans la page, au clic. Le « + » de tête
	 * précède le premier : c'est le seul qu'aucun bloc ne porte, et aucune réponse ne le touche, les
	 * blocs se rangeant tous après lui (`BlockEditor.savePositions()`). Les entrées se lisent avant la
	 * boucle, une `Collection` n'ayant qu'un curseur.
	 */
	public function getList(\Collection $cBlock): string {

		$h = $this->getInsert($cBlock->first()['choices'], s("Ajouter un élément au début"));

		foreach($cBlock as $eBlock) {
			$h .= $this->getItem($eBlock);
		}

		return $h;

	}

	/**
	 * Un bloc lu, dans l'éditeur : un clic l'ouvre. Ses liens ne mènent nulle part tant qu'on
	 * édite, le clic appartient au bloc (`BlockEditor.init()`).
	 *
	 * Le bloc ouvert est dans le `<template>` : sa barre en tête et son formulaire à la place du
	 * rendu. Le « + » est hors du template, pour rester là que le bloc soit ouvert ou non : il ajoute
	 * un bloc sous celui-ci, et suit son bloc dans toutes les réponses qui remplacent, déplacent ou
	 * retirent son enveloppe. Un template n'exécute rien et n'arme aucun éditeur : il n'y a d'instance
	 * vivante que pour le bloc que le script en a sorti (`BlockEditor.open()`). Les flèches du premier
	 * et du dernier bloc de premier niveau se masquent dans `block.css`, par leur place, pour qu'un
	 * geste sur la liste n'ait pas à rendre ses voisins ; un enfant se rend toujours avec toute sa
	 * fratrie (`block.v.php`), qui les décide ici (`getTools()`).
	 *
	 * Un enfant n'a pas de « + » à lui : celui de son parent ajoute au bout (`BlockTypeUi::render()`).
	 * Le brouillon se range sous l'id du bloc : le texte d'un départ confirmé se retrouve à sa
	 * réouverture.
	 */
	public function getItem(Block $eBlock): string {

		$eBlock->expects(['choices', 'editorOptions', 'parentType']);

		$eBlock->expects(['hasBody']);

		if($eBlock['hasBody']) {
			return $this->getContainer($eBlock);
		}

		if($eBlock['cBlock']->notEmpty()) {
			return $this->getComposite($eBlock);
		}

		$this->skipEditorLabels();

		$form = new \util\FormUi();

		$h = '<div id="block-'.$eBlock['id'].'" data-block="'.$eBlock['id'].'"'.$this->getSectionMark($eBlock).'>';

			// Un texte vidé reste un bloc (`BlockTypeLib::isEmpty()`) : lu, il montre l'invite de l'éditeur
			// au lieu d'une bande vide (`block.css`), sa `.reador` n'ayant alors aucun enfant.
			$h .= '<div class="'.$this->getItemClass($eBlock).'">';
				$h .= $this->getHint($eBlock);
				$h .= $this->getTypeUi($eBlock['type'])->render($eBlock, ['data-placeholder-empty' => s("Commencez à écrire...")]);
			$h .= '</div>';

			$h .= '<template>';

				$h .= '<div class="'.$this->getItemClass($eBlock).' block-item-selected">';

					$h .= $this->getTools($eBlock);

					// Seul un texte de premier niveau se coupe au « / » (`BlockSlash`, `doSplit`).
					$h .= $form->openAjax('/block/block:doUpdate', [
						'class' => 'block-form',
						'id' => $this->getFormId($eBlock),
						'data-block-split' => ($eBlock['type'] === BlockTypeLib::TEXT and $eBlock['parentType'] === NULL) ? '' : NULL,
					]);
						$h .= $form->hidden('id', $eBlock);
						$h .= $this->getTypeUi($eBlock['type'])->getEditable($eBlock, $form, 'block-'.$eBlock['id']);
					$h .= $form->close();

				$h .= '</div>';

			$h .= '</template>';

			if($this->isTopLike($eBlock)) {
				$h .= $this->getInsert($eBlock['choices'], $this->getInsertTitle($eBlock), $this->getSubsectionAround($eBlock));
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un conteneur qui écrit sa tête (la Section, l'Encadré, le volet) : sa tête se lit et s'ouvre comme
	 * un bloc, avec son formulaire, et son corps porte ses blocs, chacun avec son « + », dans
	 * `data-block-body`, qui nomme le parent d'un bloc posé dans un corps vide (`BlockEditor.save()`).
	 * Le « + » du corps ne propose que ce que le conteneur admet (`childChoices`).
	 */
	protected function getContainer(Block $eBlock): string {

		$eBlock->expects(['childChoices']);

		$this->skipEditorLabels();

		$form = new \util\FormUi();

		$h = '<div id="block-'.$eBlock['id'].'" data-block="'.$eBlock['id'].'" data-block-container'.$this->getSectionMark($eBlock).'>';

			$bodyHtml = '<div class="block-list block-body" data-block-body="'.$eBlock['id'].'" data-block-parent-type="'.encode($eBlock['type']).'">';

				$bodyHtml .= $this->getInsert($eBlock['childChoices'], $this->getInsertEnd($eBlock['type'], $eBlock['title']), ($eBlock['type'] === BlockTypeLib::SUBSECTION) ? $eBlock : new Block());

				foreach($eBlock['cBlock'] as $eBlockChild) {
					$bodyHtml .= $this->getItem($eBlockChild);
				}

			$bodyHtml .= '</div>';

			$h .= '<div class="'.$this->getItemClass($eBlock).'">';
				$h .= $this->getHint($eBlock);
				$h .= $this->getTypeUi($eBlock['type'])->renderHead($eBlock, $this->isBodyBelow($eBlock) ? '' : $bodyHtml);
			$h .= '</div>';

			$h .= '<template>';

				$h .= '<div class="'.$this->getItemClass($eBlock).' block-item-selected">';

					$h .= $this->getTools($eBlock);

					$h .= $form->openAjax('/block/block:doUpdate', [
						'class' => 'block-form',
						'id' => $this->getFormId($eBlock),
					]);
						$h .= $form->hidden('id', $eBlock);
						$h .= $this->getTypeUi($eBlock['type'])->getEditable($eBlock, $form, 'block-'.$eBlock['id']);
					$h .= $form->close();

				$h .= '</div>';

			$h .= '</template>';

			// Le corps d'une Section ou d'une Sous-section suit sa tête, comme à la lecture ; celui d'un volet,
			// d'un onglet ou d'un Encadré est dans sa carte, sous son titre (`BlockTypeUi::renderHead()`).
			if($this->isBodyBelow($eBlock)) {
				$h .= $bodyHtml;
			}

			// Une Sous-section n'a pas de « + » après elle : celui de la fin de son corps le porte, et y ajoute
			// la Sous-section qui la suit (`getInsert()`). Deux « + » l'un sous l'autre ne se départagent pas.
			if(
				$this->isTopLike($eBlock) and
				$eBlock['type'] !== BlockTypeLib::SUBSECTION
			) {
				$h .= $this->getInsert($eBlock['choices'], $this->getInsertTitle($eBlock), $this->getSubsectionAround($eBlock));
			}

		$h .= '</div>';

		return $h;

	}

	private function isBodyBelow(Block $eBlock): bool {
		return in_array($eBlock['type'], [BlockTypeLib::SECTION, BlockTypeLib::SUBSECTION], TRUE);
	}

	/**
	 * Un bloc de premier niveau, ou posé dans le corps d'un conteneur : il a sa barre, son nom au survol
	 * et son « + », comme au premier niveau. Un enfant d'une liste fixe (une étape, un volet) prend la
	 * forme de son parent.
	 */
	private function isTopLike(Block $eBlock): bool {
		return ($eBlock['parentType'] === NULL or $eBlock['inBody']);
	}

	/**
	 * L'enveloppe d'une section porte `data-block-section` : dans l'éditeur, elle est le bandeau de la
	 * section (`block.css`). Sa valeur est le fond enregistré de la section, qu'une section transparente
	 * montre aussi dans l'éditeur.
	 */
	private function getSectionMark(Block $eBlock): string {

		return ($eBlock['type'] === BlockTypeLib::SECTION) ? ' data-block-section="'.encode($eBlock['variant']).'"' : '';

	}

	/**
	 * Un bloc parent (`data-block-composite`) n'a pas de formulaire : il n'écrit rien lui-même, ses
	 * enfants écrivent (`BlockTypeLib::getProperties()`). Chacun des enfants est un bloc de l'éditeur,
	 * avec son enveloppe et son formulaire, posé dans la forme du parent, et le « + » du parent ajoute
	 * au bout, tant que le parent n'est pas plein (`full`). Choisi, le parent montre sa barre, qui
	 * déplace, copie ou retire le parent avec ses enfants : elle n'est pas dans un `<template>`, n'ayant
	 * aucun éditeur à armer, et `block.css` la montre. Un enfant ouvert y met la sienne
	 * (`BlockEditor.fillBand()`).
	 */
	protected function getComposite(Block $eBlock): string {

		$eBlock->expects(['full']);

		$h = '<div id="block-'.$eBlock['id'].'" data-block="'.$eBlock['id'].'" data-block-composite>';

			$h .= '<div class="block-item">';
				$h .= $this->getHint($eBlock);
				$h .= $this->getTools($eBlock);
				$h .= $this->getTypeUi($eBlock['type'])->render($eBlock, [], fn(Block $eBlockChild) => $this->getItem($eBlockChild), $eBlock['full'] === FALSE);
			$h .= '</div>';

			$h .= $this->getInsert($eBlock['choices'], $this->getInsertTitle($eBlock), $this->getSubsectionAround($eBlock));

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un enfant n'a ni le débord ni le nom au survol d'un bloc de premier niveau : il est dans le fond
	 * de son parent (`block-child`, `block.css`).
	 */
	private function getItemClass(Block $eBlock): string {
		return $this->isTopLike($eBlock) ? 'block-item' : 'block-item block-child';
	}

	/**
	 * Le nom d'un bloc de premier niveau, montré au survol dans l'écart au-dessus de lui (`block.css`) :
	 * on sait ce qu'on va ouvrir. Un enfant se nomme dans la barre de son parent, une fois ouvert. Le nom
	 * est celui de la forme, pour un type à forme fixée, comme dans la barre et le plan.
	 */
	private function getHint(Block $eBlock): string {

		if($this->isTopLike($eBlock) === FALSE) {
			return '';
		}

		$typeUi = $this->getTypeUi($eBlock['type']);

		return '<span class="block-hint">'.\Asset::icon($typeUi->getIcon($eBlock['type'])).' '.$typeUi->getName($eBlock['type'], NULL, $eBlock['variant']).'</span>';

	}

	/**
	 * Le formulaire d'un bloc est nommé : la couleur d'un encadré, dans la barre, et le nom d'un
	 * onglet, dans la tête de ses onglets, s'y rattachent sans être dedans. Un seul bloc à écrire est
	 * ouvert à la fois.
	 */
	public function getFormId(Block $eBlock): string {
		return $eBlock->exists() ? 'block-form-'.$eBlock['id'] : 'block-form-new';
	}

	/**
	 * Les libellés de l'éditeur sont dans la page, posés une fois par `getEditor()`. Sans cet appel,
	 * une réponse qui rend un bloc les répéterait avec son premier champ (`EditorUi::init()`), et le
	 * bloc rendu par un geste ne serait plus celui que rend un rechargement.
	 */
	private function skipEditorLabels(): void {
		new \editor\EditorUi()->init(FALSE);
	}

	/**
	 * La barre du bloc ouvert, dans une bande en tête de son fond : son nom, puis ses gestes. Celle
	 * d'un enfant (`block-tools-child`) prend la place de celle de son parent quand il s'ouvre
	 * (`BlockEditor.fillBand()`) : un bloc n'a jamais qu'une barre. Chaque geste porte l'id de son
	 * bloc, qu'il ne peut pas lire à sa place dans la page une fois déplacé dans la bande du parent.
	 *
	 * Un enfant se range à gauche et à droite dans une rangée (onglets, chiffres), en haut et en bas
	 * dans une colonne. Le premier et le dernier n'ont pas la flèche qui les sortirait de la fratrie.
	 * Un enfant d'un parent plein ne se copie pas (`full`, `BlockLib::duplicate()`).
	 *
	 * Un bloc à écrire de premier niveau porte « Annuler », qui le retire sans rien enregistrer
	 * (`BlockEditor.cancel()`) : sur un objet vide, rien d'autre ne ramène au choix du premier bloc. La
	 * question à poser quand le bloc porte déjà du texte voyage dans l'attribut, le script étant seul
	 * à savoir ce qui est écrit. Un enfant à écrire n'en a pas : sa barre est celle de son parent.
	 *
	 * La barre n'a pas de bouton pour enregistrer : quitter le bloc l'enregistre (`BlockEditor.close()`).
	 * Un parent n'a pas de formulaire (`getComposite()`) : le repère des étapes s'enregistre dès qu'on
	 * le choisit (`getVariantMenu()`).
	 */
	protected function getTools(Block $eBlock): string {

		$typeUi = $this->getTypeUi($eBlock['type']);
		$parentType = $eBlock['parentType'];
		// Un parent à liste fixe n'a pas de formulaire ; un conteneur écrit sa tête, et l'enregistre.
		$composite = (
			$eBlock->exists() and
			$eBlock['cBlock']->notEmpty() and
			$eBlock['hasBody'] === FALSE
		);

		$topLike = $this->isTopLike($eBlock);

		// Une étape et une sous-étape gardent leur barre sur elles (`block-tools-step`) : celle du parent est en
		// tête d'une liste qui peut être plus haute que l'écran (`BlockEditor.fillBand()`).
		$step = ($parentType === BlockTypeLib::STEPS);

		$h = '<div class="block-tools'.($topLike ? '' : ' block-tools-child').($step ? ' block-tools-step' : '').'">';

			if($step and $eBlock->exists() === FALSE) {
				$name = match($eBlock['type']) {
					BlockTypeLib::ITEM => s("Nouvelle étape"),
					BlockTypeLib::SUBSTEP => s("Nouvelle sous-étape"),
				};
			} else if($step) {
				$name = match($eBlock['type']) {
					BlockTypeLib::ITEM => s("Étape {number}", ['number' => $eBlock['stepNumber']]),
					BlockTypeLib::SUBSTEP => s("Sous-étape {letter}.", ['letter' => $this->getLetter($eBlock['substepIndex'])]),
				};
			} else {
				$name = $typeUi->getName($eBlock['type'], $topLike ? NULL : $parentType, $eBlock['variant']);
			}

			$h .= '<span class="block-type">'.\Asset::icon($typeUi->getIcon($topLike ? $eBlock['type'] : $parentType)).' '.$name.'</span>';

			// Sans le plan, sous 768 px, une étape, un Accordéon, des Onglets ou un volet ajoutent depuis leur barre
			// ce que leur rangée propose dans le plan.
			if(
				$eBlock->exists() and
				($step or in_array($eBlock['type'], [BlockTypeLib::ACCORDION, BlockTypeLib::TABS, BlockTypeLib::PANEL], TRUE))
			) {
				$h .= '<span class="hide-md-up">'.$this->getPlanMenu($eBlock).'</span>'; // second rendu du « + » de la rangée du plan, une autre colonne qu'aucune grille ne rapproche de l'étape
			}

			$h .= $this->getVariantMenu($eBlock, $composite);

			if($eBlock->exists()) {

				// Un bloc qui a sa rangée y trouve ses gestes, dans le menu de sa roue (`getPlanGear()`) : sa barre
				// ne les garde que sous 768 px, où le plan se masque (`block.css`).
				$hide = $eBlock['planRow'] ? ' hide-md-up' : ''; // second rendu des gestes de la roue du plan, une autre colonne qu'aucune grille ne rapproche du bloc
				$gestures = $this->getGestures($eBlock);
				$horizontal = in_array($parentType, [BlockTypeLib::TABS, BlockTypeLib::FIGURE], TRUE);

				if($gestures['moveTo']) {
					$h .= '<a data-dropdown="bottom-end" data-block-move-menu post-id="'.$eBlock['id'].'" data-block-move-title="'.s("Déplacer vers").'" data-block-move-top="'.s("Au premier niveau, après").'" data-block-move-none="'.s("Aucune autre place").'" class="btn btn-sm btn-outline-primary dropdown-toggle'.$hide.'">'.\main\DesignUi::getGestureLabel('arrows-move', s("Déplacer")).'</a>';
					$h .= '<div class="dropdown-list"></div>';
				}

				// Monter, descendre et dupliquer passent par le script, qui enregistre d'abord le texte en
				// cours d'écriture (`BlockEditor.save()`). Supprimer n'a rien à garder.
				if($gestures['up']) {
					$h .= '<a data-block-move="-1" post-id="'.$eBlock['id'].'" class="btn btn-only-icon btn-sm btn-outline-primary'.$hide.'">'.\Asset::icon($horizontal ? 'arrow-left' : 'arrow-up').'</a>';
				}

				if($gestures['down']) {
					$h .= '<a data-block-move="1" post-id="'.$eBlock['id'].'" class="btn btn-only-icon btn-sm btn-outline-primary'.$hide.'">'.\Asset::icon($horizontal ? 'arrow-right' : 'arrow-down').'</a>';
				}

				if($gestures['duplicate']) {
					$h .= '<a data-block-duplicate post-id="'.$eBlock['id'].'" class="btn btn-only-icon btn-sm btn-outline-primary'.$hide.'">'.\Asset::icon('copy').'</a>';
				}

				$h .= '<a '.$this->getDeleteAttributes($eBlock).' class="btn btn-only-icon btn-sm btn-outline-primary'.$hide.'">'.\Asset::icon('trash').'</a>';

			} else if($topLike or $step) {
				$h .= '<a data-block-discard="'.s("Annuler ce bloc ? Ce que vous y avez écrit sera perdu.").'" class="btn btn-sm btn-outline-primary">'.s("Annuler").'</a>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les gestes qu'un bloc enregistré admet, que sa barre et la roue de sa rangée du plan rendent tous deux.
	 * Un bloc du premier niveau ou d'un corps change de place par « Déplacer vers », rempli depuis le plan à
	 * l'ouverture (`BlockEditor.fillMoveMenu()`) ; une Section ne vit qu'au premier niveau, une Sous-section
	 * que dans une Section, à la suite des siennes. Le premier et le dernier enfant d'une liste fixe n'ont pas
	 * la flèche qui les sortirait de leur fratrie. Une vidéo ne se copie pas : l'objet n'en porte qu'une
	 * (`Block::url.video`). Un type posé une fois par objet non plus (`Block::type.placed`).
	 */
	private function getGestures(Block $eBlock): array {

		$topLike = $this->isTopLike($eBlock);

		return [
			'moveTo' => (
				$topLike and
				in_array($eBlock['type'], [BlockTypeLib::SECTION, BlockTypeLib::SUBSECTION], TRUE) === FALSE
			),
			'up' => ($topLike or $eBlock['position'] > 0),
			'down' => ($topLike or $eBlock['last'] === FALSE),
			'duplicate' => (
				$eBlock['type'] !== BlockTypeLib::VIDEO and
				$eBlock['placed'] === FALSE and
				($topLike or $eBlock['full'] === FALSE)
			),
		];

	}

	/**
	 * Le réglage d'un type à variantes, choisi dans la barre : la couleur d'un encadré, la disposition
	 * d'une vidéo, le repère des étapes, la meilleure réponse. Chaque entrée écrit le champ caché `variant`
	 * du formulaire du bloc (`BlockTypeUi::getEditable()`) et part avec son enregistrement
	 * (`BlockEditor.setVariant()`). Le menu vit dans `body` une fois ouvert (`Lime.Dropdown`) : chaque
	 * entrée nomme donc son formulaire.
	 * Un parent enregistré n'a pas de formulaire (`getComposite()`) : ses entrées portent son id et
	 * s'enregistrent dès qu'on les choisit (`BlockEditor.saveVariant()`).
	 *
	 * Le nom du réglage, ce qui précède chaque entrée, le séparateur qui la devance et la classe
	 * qu'elle pose sur le bloc viennent du type (`getVariantLabel()`, `getVariantMark()`,
	 * `hasVariantDivider()`, `getVariantClass()`) : le moteur ne sait pas ce qu'une variante change.
	 *
	 * Une forme fixée (`variantFixed`) n'a pas de menu : sa variante est choisie au « + », et la barre
	 * la dit dans son nom.
	 */
	protected function getVariantMenu(Block $eBlock, bool $composite): string {

		if(
			$eBlock['variants'] === [] or
			$eBlock['variantFixed']
		) {
			return '';
		}

		$typeUi = $this->getTypeUi($eBlock['type']);
		$values = self::p('variant')->values;

		$h = '<a data-dropdown="bottom-end" class="btn btn-sm btn-outline-primary dropdown-toggle">'.$typeUi->getVariantLabel($eBlock['type']).'</a>';
		$h .= '<div class="dropdown-list">';

			foreach($eBlock['variants'] as $variant) {

				if($typeUi->hasVariantDivider($eBlock['type'], $variant)) {
					$h .= '<div class="dropdown-divider"></div>';
				}

				$h .= '<a class="dropdown-item'.($variant === $eBlock['variant'] ? ' selected' : '').'" data-block-variant="'.encode($variant).'" data-block-variant-class="'.encode($typeUi->getVariantClass($eBlock['type'], $variant)).'" '.($composite ? 'post-id="'.$eBlock['id'].'"' : 'data-form="'.$this->getFormId($eBlock).'"').'>';
					$h .= $typeUi->getVariantMark($eBlock['type'], $variant).$values[$variant];
				$h .= '</a>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le titre du menu du « + » qui suit un bloc. Au premier niveau, il nomme ce qu'il suit et sa sorte ;
	 * dans un corps, qui n'a qu'un « + », au bout (`block.css`), il nomme le conteneur.
	 */
	private function getInsertTitle(Block $eBlock): string {

		if($eBlock['parentType'] !== NULL) {
			$eBlock->expects(['parentTitle']);
			return $this->getInsertEnd($eBlock['parentType'], $eBlock['parentTitle']);
		}

		$name = $this->getInsertName($eBlock);

		return match($eBlock['type']) {
			BlockTypeLib::SECTION => s("Ajouter un élément après la section « {name} »", ['name' => $name]),
			default => s("Ajouter un élément après l’élément « {name} »", ['name' => $name]),
		};

	}

	/**
	 * Le titre du menu du « + » d'un corps, qui nomme le conteneur et sa sorte.
	 */
	private function getInsertEnd(string $type, ?string $title): string {

		$name = ($title === NULL) ? $this->getTypeUi($type)->getName($type) : $title;

		return match($type) {
			BlockTypeLib::SECTION => s("Ajouter un élément à la fin de la section « {name} »", ['name' => $name]),
			BlockTypeLib::SUBSECTION => s("Ajouter un élément à la fin de la sous-section « {name} »", ['name' => $name]),
			default => s("Ajouter un élément à la fin de l’élément « {name} »", ['name' => $name]),
		};

	}

	/**
	 * Un bloc se nomme par son titre, ou par le nom de son type quand il n'en a pas.
	 */
	private function getInsertName(Block $eBlock): string {
		return ($eBlock['title'] === NULL) ? $this->getTypeUi($eBlock['type'])->getName($eBlock['type'], $eBlock['parentType'], $eBlock['variant']) : $eBlock['title'];
	}

	/**
	 * Un objet qui ne propose qu'une entrée, ou un parent qui n'accepte qu'un type d'enfant, ajoute ce
	 * bloc sans rien demander. Plusieurs entrées ouvrent un menu, vide ici et rempli par le script à
	 * l'ouverture depuis la liste de la page (`getMenu()`) : chaque « + » n'en porte pas une copie.
	 *
	 * Le « + » ne porte pas de place : le bloc à écrire lit la sienne dans la page quand il s'enregistre
	 * (`BlockEditor.save()`), le plan ayant pu bouger depuis. Il porte le titre de son menu (`$title`),
	 * qui dit où l'on ajoute, et que le script pose en tête de la liste (`BlockEditor.fillMenu()`).
	 *
	 * Celui du corps d'une Sous-section (`$eBlockSubsection`) est aussi celui qui la termine : son entrée
	 * Sous-section pose la suivante juste après elle, dans la Section (`data-block-insert-sibling`).
	 */
	public function getInsert(array $choices, ?string $title = NULL, Block $eBlockSubsection = new Block()): string {

		$h = '<div class="block-insert" data-block-choices="'.encode(implode(' ', array_keys($choices))).'"'.($title === NULL ? '' : ' data-block-insert-title="'.encode($title).'"').($eBlockSubsection->empty() ? '' : ' data-block-insert-sibling="'.$eBlockSubsection['id'].'"').'>';

			if(count($choices) === 1) {
				$h .= '<a data-block-insert data-type="'.encode(array_key_first($choices)).'" class="btn btn-only-icon btn-sm btn-outline-primary">'.\Asset::icon('plus-lg').'</a>';
			} else {
				$h .= '<a data-dropdown="bottom-start" data-block-insert-menu class="btn btn-sm btn-outline-primary dropdown-toggle">'.\Asset::icon('plus-lg').'</a>';
				$h .= '<div class="dropdown-list dropdown-list-4 block-insert-list"></div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La Sous-section dont un bloc est un enfant direct, que son « + » termine (`getInsert()`).
	 */
	private function getSubsectionAround(Block $eBlock): Block {
		return ($eBlock['parentType'] === BlockTypeLib::SUBSECTION) ? $eBlock['parent'] : new Block();
	}

	/**
	 * Le plan : une ligne par bloc, dans l'ordre, que l'on range à la poignée. Il s'efface sous
	 * 768 px, où les flèches du bloc ouvert rangent seules. Son titre vient de l'usage (« Plan de la
	 * leçon ») : le moteur ne nomme pas les objets qui portent ses blocs.
	 *
	 * Le plan ne compte que les blocs enregistrés : un objet sans bloc le dit, y compris pendant
	 * l'écriture de son premier bloc. Une ligne seule n'a rien avec quoi s'échanger : sa poignée se
	 * masque dans `block.css`, par sa place, comme les flèches d'un bloc seul, pour qu'un bloc ajouté
	 * n'ait à apporter que sa ligne (`block.v.php`, `doCreate`).
	 */
	public function getPlan(\Collection $cBlock, string $owner, int $reference): string {

		$ownerUi = BlockSetting::resolve($owner, 'BlockOwnerUi');

		$h = '<div id="block-plan">';

			$h .= \main\DesignUi::getTitle('h4', new $ownerUi()->getPlanTitle($owner), $cBlock->notEmpty() ? \main\DesignUi::getCounter($cBlock->count()) : '');

			if($cBlock->empty()) {
				$h .= '<div class="util-empty">'.s("Aucun bloc").'</div>';
			} else {

				$rows = '';

				foreach($cBlock as $eBlock) {
					$rows .= $this->getPlanRow($eBlock);
				}

				$h .= \main\DesignUi::getDeckFold($rows, foldAttributes: [
					'onrender' => 'BlockEditor.initPlan(this)',
					'data-sort-url' => '/block/block:doUpdatePositions',
					'post-owner' => $owner,
					'post-reference' => $reference,
				]);

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une ligne du plan nomme le type de son bloc, sauf celle d'une section, qui écrit son titre : le plan
	 * se lit alors comme la table des parties de l'objet.
	 */
	public function getPlanRow(Block $eBlock): string {

		$typeUi = $this->getTypeUi($eBlock['type']);

		$eBlock->expects(['container', 'hasBody', 'childTypes']);

		// Un Accordéon ou des Onglets d'un seul volet tiennent sur une rangée, nommée du titre du volet, qui
		// porte le corps du volet : le plan ne compte pas une ligne pour un parent qui n'a rien à départager.
		// Le volet reste dans l'arbre posté (`data-plan-only`, `BlockEditor.getPlanTree()`).
		$eBlock->expects(['planOnly']);
		$eBlockOnly = $eBlock['planOnly'] ? $eBlock['cBlock']->first() : new Block();

		$eBlockBody = $eBlockOnly->notEmpty() ? $eBlockOnly : $eBlock;
		$eBlockBody->expects(['hasBody', 'childTypes']);

		$name = match($eBlock['type']) {
			BlockTypeLib::SECTION => '<b>'.encode($eBlock['title']).'</b>',
			BlockTypeLib::PANEL, BlockTypeLib::SUBSECTION => encode($eBlock['title']),
			default => $eBlockOnly->notEmpty() ? encode($eBlockOnly['title']) : $typeUi->getName($eBlock['type'], NULL, $eBlock['variant']),
		};

		// Une rangée qui porte des rangées les replie par sa flèche (`BlockEditor.foldPlan()`) : sa branche
		// (`block-plan-parent`) bascule `block-plan-parent-open`, qui montre ses rangées (`block-plan-children`).
		$fold = (
			($eBlock['container'] or $eBlock['type'] === BlockTypeLib::STEPS) and
			$eBlockBody['cBlock']->notEmpty()
		);

		$row = $fold ? $this->getPlanFold() : '';
		$row .= '<span class="util-deck-row-name util-text-ellipsis">'.\Asset::icon($typeUi->getIcon($eBlock['type'])).' '.$name.'</span>';
		// Toute rangée porte ses gestes, donc des menus : c'est un `div`, un lien ne contenant pas de lien.
		$row .= $this->getPlanTools($eBlock);

		// Les étapes ont leurs rangées sous celle de leur liste, qui se glissent dans leur liste et jamais
		// ailleurs (`BlockEditor.initPlan()`) : leur liste ne prend pas `block-plan-list`, celle des corps.
		if($eBlock['type'] === BlockTypeLib::STEPS) {

			$h = '<div class="block-plan-item block-plan-parent block-plan-parent-open" data-sort-id="'.$eBlock['id'].'" data-block-type="'.encode($eBlock['type']).'">';
				$h .= '<div id="block-plan-'.$eBlock['id'].'" class="util-deck-row block-plan-row" data-block-plan="'.$eBlock['id'].'">'.$row.'</div>';
				$h .= '<div class="block-plan-steps block-plan-children">'.$this->getPlanSteps($eBlock['cBlock']).'</div>';
			$h .= '</div>';

			return $h;

		}

		// Une rangée de conteneur porte celles de son corps, en retrait sous elle, qui se glissent d'un corps
		// à l'autre (`BlockEditor.initPlan()`) ; une autre rangée garde sa forme, sa poignée comprise.
		if($eBlock['container'] === FALSE) {
			return '<div id="block-plan-'.$eBlock['id'].'" class="util-deck-row block-plan-row" data-sort-id="'.$eBlock['id'].'" data-block-type="'.encode($eBlock['type']).'" data-block-plan="'.$eBlock['id'].'">'.$row.'</div>';
		}

		$h = '<div class="block-plan-item block-plan-parent block-plan-parent-open" data-sort-id="'.$eBlock['id'].'" data-block-type="'.encode($eBlock['type']).'" data-block-type-name="'.encode($typeUi->getName($eBlock['type'], $eBlock['parentType'], $eBlock['variant'])).'"'.($eBlockOnly->notEmpty() ? ' data-plan-only="'.$eBlockOnly['id'].'"' : '').'>';

			$h .= '<div id="block-plan-'.$eBlock['id'].'" class="util-deck-row block-plan-row" data-block-plan="'.$eBlock['id'].'">'.$row.'</div>';

			// Le corps ne reçoit au glisser que les types qu'il admet (`BlockEditor.initPlan()`).
			$h .= '<div class="block-plan-list block-plan-children" data-plan-parent="'.$eBlockBody['id'].'" data-plan-accepts="'.encode(implode(' ', $eBlockBody['childTypes'])).'"'.($eBlockBody['hasBody'] ? '' : ' data-plan-fixed').'>';

				foreach($eBlockBody['cBlock'] as $eBlockChild) {
					$h .= $this->getPlanRow($eBlockChild);
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La flèche qui replie les rangées portées par une rangée, dans le plan seulement.
	 */
	private function getPlanFold(): string {
		return \main\DesignUi::getFoldChevron('block-plan-fold', ['data-block-plan-fold']);
	}

	/**
	 * Les rangées d'une liste d'étapes : chaque étape, puis ses sous-étapes en retrait sous elle, dans une
	 * liste toujours posée, vide comprise, pour qu'une sous-étape glissée d'une autre étape s'y pose
	 * (`BlockEditor.initPlan()`). Le numéro et la lettre viennent de leur place (`block.css`, compteurs) :
	 * une rangée glissée prend ceux de sa nouvelle place, et une rangée dont la suppression attend son
	 * « Annuler », masquée, ne compte plus.
	 */
	private function getPlanSteps(\Collection $cBlock): string {

		// Les sous-étapes se rangent sous leur étape avant d'écrire : la rangée d'une étape porte sa flèche
		// selon qu'une sous-étape la suit.
		$steps = [];

		foreach($cBlock as $eBlock) {

			if($eBlock['type'] === BlockTypeLib::ITEM) {
				$steps[] = [$eBlock, []];
			} else {
				$steps[array_key_last($steps)][1][] = $eBlock;
			}

		}

		$h = '';

		foreach($steps as [$eBlockStep, $substeps]) {

			$h .= '<div class="block-plan-step block-plan-parent block-plan-parent-open" data-sort-id="'.$eBlockStep['id'].'" data-block-type="'.encode($eBlockStep['type']).'">';
				$h .= $this->getPlanStepRow($eBlockStep, $substeps !== []);
				$h .= '<div class="block-plan-substeps block-plan-children">';

					foreach($substeps as $eBlockSubstep) {
						$h .= $this->getPlanStepRow($eBlockSubstep, FALSE);
					}

				$h .= '</div>';
			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * La rangée d'une étape ou d'une sous-étape, à la forme de celle d'un bloc : poignée, puis son numéro
	 * ou sa lettre à la place de l'icône, son nom et ses gestes. Celle d'une sous-étape porte son id de
	 * rang, celle d'une étape le laisse à l'enveloppe qu'elle glisse avec ses sous-étapes.
	 */
	private function getPlanStepRow(Block $eBlock, bool $fold): string {

		$eBlock->expects(['planName']);

		$sort = ($eBlock['type'] === BlockTypeLib::SUBSTEP) ? ' data-sort-id="'.$eBlock['id'].'" data-block-type="'.encode($eBlock['type']).'"' : '';

		$h = '<div id="block-plan-'.$eBlock['id'].'" class="util-deck-row block-plan-row" data-block-plan="'.$eBlock['id'].'"'.$sort.'>';
			$h .= $fold ? $this->getPlanFold() : '';
			$h .= '<span class="util-deck-row-name util-text-ellipsis block-plan-name"><span class="block-plan-text">'.encode($eBlock['planName']).'</span></span>';
			$h .= $this->getPlanTools($eBlock);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les gestes d'une rangée du plan, montrés sur la rangée survolée ou choisie (`block.css`) : ajouter à
	 * côté, pour une étape, une sous-étape, une sous-section, un Accordéon, des Onglets ou un volet, la roue
	 * de ses gestes, puis la poignée qui la glisse. Le « + » et la roue sont des `button` : ils prennent le
	 * focus au clavier, ce qui montre les gestes de leur rangée (`:focus-within`, `block.css`), quand le
	 * navigateur ne le donne jamais à un `a` sans `href`. La roue n'est donc pas celle de `DesignUi::getGear()`.
	 */
	private function getPlanTools(Block $eBlock): string {

		$h = '<span class="block-plan-tools">';

			if($this->hasPlanMenu($eBlock)) {
				$h .= $this->getPlanMenu($eBlock);
			}

			$h .= $this->getPlanGear($eBlock);

			// La poignée ferme la rangée, à droite, sur la même colonne pour toutes : elle ne se montre qu'avec
			// les gestes, et tient comme eux sans pousser le nom (`block.css`).
			$h .= \main\DesignUi::getDragHandle();

		$h .= '</span>';

		return $h;

	}

	/**
	 * Les blocs dont la rangée porte un « + » : ce qui s'ajoute à côté d'eux ne s'ajoute nulle part ailleurs
	 * dans l'éditeur, une liste d'étapes, un Accordéon ou des Onglets enregistrés n'ayant pas de « + » dans
	 * le contenu (`BlockTypeUi::getChildInsert()`).
	 */
	private function hasPlanMenu(Block $eBlock): bool {
		return in_array($eBlock['type'], [BlockTypeLib::ITEM, BlockTypeLib::SUBSTEP, BlockTypeLib::SUBSECTION, BlockTypeLib::ACCORDION, BlockTypeLib::TABS, BlockTypeLib::PANEL], TRUE);
	}

	/**
	 * La roue d'une rangée : les gestes que la barre du bloc ouvert porte sous 768 px (`getGestures()`). Sa
	 * liste vit dans `body` une fois ouverte (`Lime.Dropdown`), hors de l'écoute de l'éditeur : chaque entrée
	 * porte l'id de son bloc, et `data-block-plan-gesture` dit au script qu'elle vient du plan
	 * (`BlockEditor.prepareGesture()`). « Déplacer vers » déplie sur place ses destinations, lues dans le plan
	 * à l'ouverture de la roue (`BlockEditor.fillMoveMenu()`).
	 */
	private function getPlanGear(Block $eBlock): string {

		$gestures = $this->getGestures($eBlock);
		$id = ' post-id="'.$eBlock['id'].'" data-block-plan-gesture';

		$h = '';

		if($gestures['moveTo']) {
			$h .= '<a class="dropdown-item dropdown-item-group" data-dropdown-keep data-block-move-group'.$id.' data-block-move-top="'.s("Au premier niveau, après").'" data-block-move-none="'.s("Aucune autre place").'" '.attr('onclick', 'this.classList.toggle("dropdown-item-group-open")').'>';
				$h .= '<span class="dropdown-item-group-chevron">'.\Asset::icon('chevron-down').'</span>';
				$h .= '<span>'.s("Déplacer vers").'</span>';
			$h .= '</a>';
			$h .= '<div class="dropdown-item-group-items"></div>';
		}

		if($gestures['up']) {
			$h .= '<a class="dropdown-item" data-block-move="-1"'.$id.'>'.\Asset::icon('arrow-up').' '.s("Monter").'</a>';
		}

		if($gestures['down']) {
			$h .= '<a class="dropdown-item" data-block-move="1"'.$id.'>'.\Asset::icon('arrow-down').' '.s("Descendre").'</a>';
		}

		if($gestures['duplicate']) {
			$h .= '<a class="dropdown-item" data-block-duplicate'.$id.'>'.\Asset::icon('copy').' '.s("Dupliquer").'</a>';
		}

		$h .= '<div class="dropdown-divider"></div>';
		$h .= '<a class="dropdown-item" '.$this->getDeleteAttributes($eBlock).' data-block-plan-gesture>'.\Asset::icon('trash').' '.s("Supprimer").'</a>';

		$gear = '<button type="button" data-dropdown="bottom-end" class="btn btn-only-icon btn-sm btn-color-primary block-plan-tool">'.\Asset::icon('gear-fill').'</button>';
		$gear .= '<div class="dropdown-list">'.$h.'</div>';

		return $gear;

	}

	/**
	 * Le « + » d'une étape, d'une sous-étape, d'une sous-section, d'un Accordéon, d'Onglets ou d'un volet.
	 * Ce qu'il ajoute arrive juste après la rangée : une étape neuve après la dernière sous-étape de l'étape
	 * (`stepEnd`), une sous-étape neuve juste après l'étape ou la sous-étape dont on part, un volet après le
	 * dernier (`panelEnd`) ou juste après le volet dont on part. Le bloc à écrire se pose dans le contenu
	 * (`BlockEditor.insertAt()`), et naît après son voisin comme celui de tout « + ». Le volet neuf est
	 * l'enfant du parent de la rangée, ou de celui du volet (`data-block-parent-type`).
	 */
	public function getPlanMenu(Block $eBlock): string {

		$panel = fn(string $parentType) => match($parentType) {
			BlockTypeLib::ACCORDION => s("Ajouter un volet"),
			BlockTypeLib::TABS => s("Ajouter un onglet"),
		};

		$entries = match($eBlock['type']) {
			BlockTypeLib::ITEM => [
				[BlockTypeLib::ITEM, $eBlock['stepEnd'], 'list-ol', s("Ajouter une étape"), s("Nouvelle étape"), $eBlock['parentType']],
				[BlockTypeLib::SUBSTEP, $eBlock['id'], 'arrow-return-right', s("Ajouter une sous-étape"), s("Nouvelle sous-étape"), $eBlock['parentType']],
			],
			BlockTypeLib::SUBSTEP => [
				[BlockTypeLib::ITEM, $eBlock['stepEnd'], 'list-ol', s("Ajouter une étape"), s("Nouvelle étape"), $eBlock['parentType']],
				[BlockTypeLib::SUBSTEP, $eBlock['id'], 'arrow-return-right', s("Ajouter une sous-étape"), s("Nouvelle sous-étape"), $eBlock['parentType']],
			],
			BlockTypeLib::SUBSECTION => [
				[BlockTypeLib::SUBSECTION, $eBlock['id'], 'type-h3', s("Ajouter une sous-section"), NULL, $eBlock['parentType']],
			],
			BlockTypeLib::ACCORDION, BlockTypeLib::TABS => [
				[BlockTypeLib::PANEL, $eBlock['panelEnd'], 'plus-lg', $panel($eBlock['type']), NULL, $eBlock['type']],
			],
			BlockTypeLib::PANEL => [
				[BlockTypeLib::PANEL, $eBlock['id'], 'plus-lg', $panel($eBlock['parentType']), NULL, $eBlock['parentType']],
			],
		};

		$h = '<button type="button" data-dropdown="bottom-end" data-block-plan-menu post-id="'.$eBlock['id'].'" class="btn btn-only-icon btn-sm btn-outline-primary block-plan-tool">'.\Asset::icon('plus-lg').'</button>';
		$h .= '<div class="dropdown-list">';

			foreach($entries as [$type, $after, $icon, $label, $rowName, $parentType]) {
				$h .= '<a class="dropdown-item" data-block-insert-at="'.$type.'" data-block-parent-type="'.$parentType.'" data-block-after="'.$after.'"'.($rowName === NULL ? '' : ' data-block-plan-new="'.encode($rowName).'"').'>'.\Asset::icon($icon).' '.$label.'</a>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La lettre d'une sous-étape, de son rang sous son étape (0 pour « a »), comme la liste lettrée la
	 * pose (`util-procedure-sub`, `lower-alpha`).
	 */
	public function getLetter(int $index): string {
		return chr(ord('a') + $index);
	}

	/**
	 * La corbeille. Une étape, une sous-étape ou une sous-section part tout de suite, et la pastille qui
	 * le dit laisse dix secondes pour l'annuler (`BlockEditor.remove()`) : leurs mots sont ici, le script
	 * n'en écrit aucun. Les autres blocs posent encore la question avant de partir. La barre en fait un
	 * bouton, la roue du plan une entrée de son menu.
	 */
	private function getDeleteAttributes(Block $eBlock): string {

		$attributes = 'data-block-delete post-id="'.$eBlock['id'].'"';

		if($eBlock['parentType'] === BlockTypeLib::STEPS) {

			if($eBlock['type'] === BlockTypeLib::ITEM) {
				$message = ($eBlock['substepCount'] === 0) ?
					s("Étape {number} supprimée", ['number' => $eBlock['stepNumber']]) :
					p("Étape {number} et sa sous-étape supprimées", "Étape {number} et ses {value} sous-étapes supprimées", $eBlock['substepCount'], ['number' => $eBlock['stepNumber']]);
				$detail = $eBlock['title'];
			} else {
				$message = s("Sous-étape {letter}. de l’étape {number} supprimée", ['letter' => $this->getLetter($eBlock['substepIndex']), 'number' => $eBlock['stepNumber']]);
				$detail = $eBlock['planName'];
			}

		} else if($eBlock['type'] === BlockTypeLib::SUBSECTION) {

			$message = ($eBlock['cBlock']->empty()) ?
				s("Sous-section supprimée") :
				p("Sous-section et son élément supprimés", "Sous-section et ses {value} éléments supprimés", $eBlock['cBlock']->count());
			$detail = $eBlock['title'];

		} else {
			return $attributes.' data-block-delete-confirm="'.s("Supprimer ce bloc ?").'"';
		}

		return $attributes.' data-block-delete-message="'.encode($message).'" data-block-delete-detail="'.encode($detail ?? '').'" data-block-delete-undo="'.s("Annuler").'"';

	}

	/**
	 * La paire d'un type, résolue depuis sa valeur (`block-text` → `\block\BlockTypeUi`) : le
	 * moteur ne nomme aucun type, pas même les siens. Elle reçoit cette lecture, pour rendre le corps d'un
	 * conteneur avec le même `$around` ; une paire qui n'en rend pas n'a pas de constructeur, et PHP
	 * ignore alors l'argument.
	 */
	private function getTypeUi(string $type): object {

		$class = BlockSetting::resolve($type, 'BlockTypeUi');

		return new $class($this);

	}

	/**
	 * L'adresse d'une image de texte déposée par l'API (`block/image`), celle que l'éditeur écrit dans
	 * sa figure : le format `l`, et l'original pour un GIF, qu'un format retaillé figerait.
	 */
	public function getFigureUrl(array $media): string {

		$format = (\media\MediaUi::getExtension($media['hash']) === 'gif') ? NULL : 'l';

		return new \media\EditorUi()->getUrlByHash($media['hash'], $format, $media['version']);

	}

	/**
	 * La figure prête à coller dans un texte, avec les attributs que l'éditeur pose (`editor.js`) et
	 * que le nettoyage exige (`XmlLib::FIGURE_ATTRIBUTES`, `IMAGE_ATTRIBUTES`) : un oubli y ferait
	 * une photo perdue, donc un refus `content.figure`. Une légende se pose en `<figcaption>` après
	 * l'image, plusieurs images d'une même figure se lisent en mosaïque.
	 */
	public function getFigure(array $media): string {

		$attributes = [
			'data-type' => 'image',
			'data-url' => $this->getFigureUrl($media),
			'data-color' => $media['color'],
			'data-w' => $media['width'],
			'data-h' => $media['height'],
			'data-xyz' => $media['hash'],
			'data-xyz-w' => $media['width'],
			'data-xyz-h' => $media['height'],
			'data-xyz-version' => $media['version'],
		];

		return '<figure data-interactive="true"><div '.attrs($attributes).'></div></figure>';

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Block::model()->describer($property, [
			'type' => s("Type"),
			'variant' => s("Couleur"),
			'title' => s("Titre"),
			'content' => s("Texte"),
			'url' => s("Adresse"),
		]);

		switch($property) {

			case 'variant' :
				$d->values = [
					BlockTypeLib::INFO => s("Information"),
					BlockTypeLib::SUCCESS => s("Conseil"),
					BlockTypeLib::WARNING => s("Attention"),
					BlockTypeLib::DEFINITION => s("Définition"),
					BlockTypeLib::FULL => s("Pleine largeur"),
					BlockTypeLib::SMALL => s("Petite"),
					BlockTypeLib::LEFT => s("À gauche du texte"),
					BlockTypeLib::RIGHT => s("À droite du texte"),
					BlockTypeLib::NUMBERS => s("Pas à pas"),
					BlockTypeLib::INLINE => s("Numéros dans le texte"),
					BlockTypeLib::CHECK => s("Coches"),
					BlockTypeLib::REGULAR => s("Ordinaire"),
					BlockTypeLib::BEST => s("Meilleure réponse"),
					BlockTypeLib::PLAIN => s("Aucune"),
					BlockTypeLib::MORE => s("Pour aller plus loin"),
					BlockTypeLib::SETTING => s("Paramétrage"),
					BlockTypeLib::FAQ => s("Question fréquente"),
					BlockTypeLib::CARD => s("Carte"),
					BlockTypeLib::TRANSPARENT => s("Transparent"),
					BlockTypeLib::HERO => s("Couleur de l'en-tête"),
					BlockTypeLib::EXAMPLE => s("Exemple"),
					BlockTypeLib::RECAP => s("Résumé"),
					BlockTypeLib::SOURCES => s("Sources"),
				];
				break;

		}

		return $d;

	}

}
?>
