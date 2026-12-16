<?php
namespace block;

/**
 * Les blocs d'un objet, rangés par `position` à partir de 0, sans trou, dans chaque fratrie : le
 * premier niveau d'un côté, les enfants de chaque parent de l'autre (`owner`, `reference`, `parent`).
 * Toute écriture date l'objet qui les porte par le `touch()` de son usage : une leçon dont on déplace
 * un bloc a changé.
 *
 * L'arbre se monte ici et nulle part ailleurs : un bloc lu porte ses enfants dans `cBlock`, et
 * l'interface ne voit jamais la liste à plat.
 */
class BlockLib extends BlockCrud {

	// La forme d'une Section d'avant son fond et la forme de son surtitre : celle que ses reprises lui
	// écrivent (`fillSectionsVariant()`, `fillSectionsKickerStyle()`) et que la lecture lui prête d'ici là
	// (`fillFormerSections()`).
	const FORMER_SECTION_VARIANT = BlockTypeLib::CARD;
	const FORMER_SECTION_KICKER_STYLE = BlockTypeLib::KICKER_TEXT;

	/**
	 * Le type seul. Un bloc naît d'un bloc à écrire, avec ce qui y est écrit : la page y ajoute les
	 * propriétés que déclare le type posté (`block.p.php`), une fois le type admis par l'usage.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['type'];
	}

	/**
	 * Ce qu'un bloc construit à sa création, pour le type posté : le type et ce qu'il écrit, s'il est
	 * admis à cette place, sinon le type seul, que `Block::type.allowed` refuse alors au lieu du `match`
	 * de `BlockTypeLib`, qui lèverait. La place est celle de `Block::type.allowed` : sous un parent, ce
	 * qu'il porte ; au premier niveau, ce que l'objet propose. `parent` est posé entier, `eOwner` aussi
	 * au premier niveau.
	 */
	public static function getPropertiesCreateByType(Block $e, mixed $type): array {

		if(in_array($type, self::getTypesAllowed($e), TRUE)) {
			return array_merge(self::getPropertiesCreate(), BlockSetting::resolve($type, 'BlockTypeLib')::getPropertiesCreate($type));
		} else {
			return self::getPropertiesCreate();
		}

	}

	/**
	 * Les types admis à la place d'un bloc : au premier niveau, ce que l'objet propose ; sous un parent,
	 * ce que son type admet (`getTypesByParent()`). `parent` est posé entier, et `eOwner` aussi quand
	 * l'objet est lu : au premier niveau, et sous un parent qui admet les types de l'objet. Un parent à
	 * liste fixe n'a pas besoin de l'objet, que la page et l'API posent pourtant toujours.
	 */
	public static function getTypesAllowed(Block $e): array {

		$e->expects(['owner', 'parent']);

		if($e['parent']->empty()) {
			return array_merge(self::getTypesByOwner($e), self::getTypesPlaced($e['owner']));
		}

		$e['parent']->expects(['type']);

		$parentType = $e['parent']['type'];
		$scope = BlockSetting::resolve($parentType, 'BlockTypeLib')::getChildrenScope($parentType);

		return self::getTypesByParent($parentType, ($scope === NULL) ? [] : self::getTypesByOwner($e));

	}

	private static function getTypesByOwner(Block $e): array {

		$e->expects(['eOwner']);

		return BlockSetting::resolve($e['owner'], 'BlockOwnerLib')::getTypesByOwner($e['owner'], $e['eOwner']);

	}

	/**
	 * Les types que l'usage pose une fois par objet, au premier niveau, sans les proposer
	 * (`getTypesPlaced()` de `BlockOwnerLib`) : ni le « + », ni le « / », ni les tuiles ne les offrent, et
	 * aucun parent ne les admet, puisqu'ils ne sont pas parmi les types de l'objet. `create()` en refuse un
	 * second, `duplicate()` toute copie.
	 */
	private static function getTypesPlaced(string $owner): array {
		return BlockSetting::resolve($owner, 'BlockOwnerLib')::getTypesPlaced($owner);
	}

	/**
	 * Le bloc est-il d'un type que l'usage pose une fois par objet (`getTypesPlaced()`) ? Il n'a pas de copie,
	 * et son retrait rend le bouton qui le pose (`data-block-placed`, vue de `doDelete`).
	 */
	public static function isPlaced(Block $e): bool {

		$e->expects(['owner', 'type']);

		return in_array($e['type'], self::getTypesPlaced($e['owner']), TRUE);

	}

	/**
	 * Les types qu'un parent admet sous lui, le point d'admission de tout le moteur : la liste fixe de
	 * ses enfants, ou, selon son scope (`BlockTypeLib::getChildrenScope()`), les types de l'objet
	 * (`$types`) sans les conteneurs, ou sans ceux qui en admettent eux-mêmes : une Section n'entre
	 * jamais dans une Section. La barre horizontale n'entre dans aucun corps : elle sépare deux parties de
	 * l'objet, et une partie est une Section. S'y ajoutent ceux que le parent admet quel que soit l'objet
	 * (`BlockTypeLib::getChildrenExtra()`). Le scope se lit sur le type, et non sur un élément : le « + » d'un objet
	 * prépare ses blocs à écrire avant qu'aucun parent n'existe (`getNew()`).
	 */
	public static function getTypesByParent(string $parentType, array $types): array {

		/** @var class-string<BlockTypeLib> $typeLib */
		$typeLib = BlockSetting::resolve($parentType, 'BlockTypeLib');

		$typesByScope = match($typeLib::getChildrenScope($parentType)) {
			NULL => $typeLib::getChildren($parentType),
			BlockTypeLib::CONTENTS => array_values(array_filter($types, fn(string $type) => (
				$type !== BlockTypeLib::DIVIDER and
				BlockSetting::resolve($type, 'BlockTypeLib')::isContainer($type) === FALSE
			))),
			BlockTypeLib::CONTAINERS => array_values(array_filter($types, fn(string $type) => (
				$type !== BlockTypeLib::DIVIDER and
				BlockSetting::resolve($type, 'BlockTypeLib')::getChildrenScope($type) !== BlockTypeLib::CONTAINERS
			))),
		};

		// Les types qu'un conteneur admet en plus de son scope ne dépendent pas de l'objet : la Sous-section
		// n'est le type d'aucun premier niveau.
		$typesExtra = array_diff($typeLib::getChildrenExtra($parentType), $typesByScope);

		return array_values(array_merge($typesByScope, $typesExtra));

	}

	/**
	 * Un usage posté est un texte libre : il n'ouvre une classe que si son package existe et que
	 * l'usage figure parmi ceux que ce package déclare. Le package se vérifie avant la classe, pour ne
	 * jamais demander à l'autoloader un nom forgé.
	 */
	public static function isOwner(string $owner): bool {

		if(array_key_exists(BlockSetting::getPackage($owner), \Package::getList()) === FALSE) {
			return FALSE;
		}

		$class = BlockSetting::resolve($owner, 'BlockOwnerLib');

		return (
			class_exists($class) and
			in_array($owner, $class::getOwners(), TRUE)
		);

	}

	/**
	 * Les entrées du « + », du « / » et des tuiles, une par type, et une par variante pour un type à
	 * forme fixée (`isVariantFixed()`), dans l'ordre des types. Chacune a sa clé, le type seul ou
	 * `<type>:<variante>`, que le balisage porte pour retrouver le bloc à écrire de l'entrée
	 * (`BlockUi::getNew()`). La variante d'une autre entrée est `NULL` : son bloc naît sur la première,
	 * et l'auteur la change dans la barre.
	 *
	 * `start` dit si l'entrée ouvre un objet vide, parmi les tuiles du premier bloc : un type qui n'écrit
	 * rien et ne porte rien, comme la barre horizontale, ne fait que séparer deux blocs, et n'a rien à
	 * séparer dans un objet vide.
	 */
	public static function getChoices(array $types): array {

		$choices = [];

		foreach($types as $type) {

			/** @var class-string<BlockTypeLib> $typeLib */
			$typeLib = BlockSetting::resolve($type, 'BlockTypeLib');

			$start = (
				$typeLib::getChildren($type) !== [] or
				$typeLib::getChildrenScope($type) !== NULL or
				$typeLib::getPropertiesCreate($type) !== []
			);

			if($typeLib::isVariantFixed($type)) {

				foreach($typeLib::getVariants($type) as $variant) {
					$choices[$type.':'.$variant] = ['type' => $type, 'variant' => $variant, 'container' => $typeLib::isContainer($type), 'start' => $start];
				}

			} else {
				$choices[$type] = ['type' => $type, 'variant' => NULL, 'container' => $typeLib::isContainer($type), 'start' => $start];
			}

		}

		return $choices;

	}

	/**
	 * Les blocs à écrire qu'ajoute le « + », un par entrée du menu (`getChoices()`) et un enfant par
	 * parent, rendus une fois dans la page (`BlockUi::getEditor()`) et posés au clic : le « + » ne
	 * demande rien au serveur. Un enfant prend la forme de son parent (une étape, un pli, un onglet, un
	 * chiffre), d'où un bloc à écrire par parent et non un seul par type d'enfant. Le bloc naît à son
	 * premier enregistrement, après celui qui le précède alors dans la page. Un type à variantes s'ouvre
	 * sur la première, une forme fixée sur celle de son entrée. `$types` sont ceux que l'objet propose
	 * (`getTypesByOwner()` de l'usage), lus une fois par la page.
	 */
	public static function getNew(string $owner, int $reference, array $types): \Collection {

		$cBlock = new \Collection();

		foreach(self::getChoices($types) as $choice => ['type' => $type, 'variant' => $variant]) {
			$cBlock[$choice] = self::getNewBlock($owner, $reference, $choice, $type, $variant, NULL);
		}

		// Un enfant à liste fixe d'un type de l'objet (le volet d'un Accordéon) peut admettre à son tour
		// les types de l'objet : ses blocs à écrire se préparent aussi, un niveau plus bas. Un type posé une
		// fois par objet (`getTypesPlaced()`) n'est pas au menu, mais le « + » de son corps en a besoin.
		foreach(array_merge($types, self::getTypesPlaced($owner)) as $parentType) {

			self::addNewChildren($cBlock, $owner, $reference, $parentType, $types);

			/** @var class-string<BlockTypeLib> $typeLib */
			$typeLib = BlockSetting::resolve($parentType, 'BlockTypeLib');

			// La Sous-section d'une Section prépare aussi les siens.
			foreach(array_merge($typeLib::getChildren($parentType), $typeLib::getChildrenExtra($parentType)) as $childType) {

				if(BlockSetting::resolve($childType, 'BlockTypeLib')::getChildrenScope($childType) !== NULL) {
					self::addNewChildren($cBlock, $owner, $reference, $childType, $types);
				}

			}

		}

		return $cBlock;

	}

	/**
	 * Les blocs à écrire sous un parent, rangés sous `<clé>-<type du parent>` : un par enfant de sa liste
	 * fixe, ou un par entrée des types qu'il admet (`getTypesByParent()`), qui ont leurs variantes et
	 * leurs formes fixées comme au premier niveau.
	 */
	private static function addNewChildren(\Collection $cBlock, string $owner, int $reference, string $parentType, array $types): void {

		if(BlockSetting::resolve($parentType, 'BlockTypeLib')::getChildrenScope($parentType) === NULL) {

			foreach(BlockSetting::resolve($parentType, 'BlockTypeLib')::getChildren($parentType) as $type) {
				$cBlock[$type.'-'.$parentType] = self::getNewBlock($owner, $reference, $type, $type, NULL, $parentType);
			}

		} else {

			foreach(self::getChoices(self::getTypesByParent($parentType, $types)) as $choice => ['type' => $type, 'variant' => $variant]) {
				$cBlock[$choice.'-'.$parentType] = self::getNewBlock($owner, $reference, $choice, $type, $variant, $parentType);
			}

		}

	}

	/**
	 * `$choice` est la clé de l'entrée qui pose le bloc (`getChoices()`), que son formulaire porte pour
	 * le script ; celle d'un enfant est son type, le « + » d'un parent n'ajoutant qu'un type.
	 */
	private static function getNewBlock(string $owner, int $reference, string $choice, string $type, ?string $variant, ?string $parentType): Block {

		/** @var class-string<BlockTypeLib> $typeLib */
		$typeLib = BlockSetting::resolve($type, 'BlockTypeLib');

		$variant ??= self::getDefaultVariant($type);

		return new Block([
			'owner' => $owner,
			'reference' => $reference,
			'parent' => new Block(),
			'parentType' => $parentType,
			'inBody' => ($parentType !== NULL and BlockSetting::resolve($parentType, 'BlockTypeLib')::getChildrenScope($parentType) !== NULL),
			'childChoices' => [],
			'container' => $typeLib::isContainer($type),
			'hasBody' => ($typeLib::getChildrenScope($type) !== NULL),
			'choice' => $choice,
			'type' => $type,
			'variants' => $typeLib::getVariants($type),
			'variantFixed' => $typeLib::isVariantFixed($type),
			'childTypes' => $typeLib::getChildren($type),
			'variant' => $variant,
			'title' => NULL,
			'content' => NULL,
			'url' => NULL,
			'settings' => $typeLib::getDefaultSettings($type, $variant),
			'full' => FALSE,
			'editorOptions' => self::getEditorOptions($owner, $type, $parentType),
		]);

	}

	/**
	 * Les options d'éditeur du texte d'un bloc, que son type donne pour son usage, seule source pour
	 * l'éditeur (`getNewBlock()`, `fillEditor()`) comme pour l'écriture (`Block::content`). Un
	 * `block-item` prend celles de son parent : il est une étape, un pli, un onglet ou un chiffre selon
	 * lui, et son texte a la place que cette forme lui donne. Un parent qui naît porte le texte de son
	 * premier enfant (`create()`), jugé avec ces mêmes options. Sans parent, un item n'a pas de place où
	 * s'écrire (`Block::type.allowed`) et garde les options de son type.
	 */
	public static function getEditorOptions(string $owner, string $type, ?string $parentType): array {

		if(
			BlockTypeLib::isItem($type) and
			$parentType !== NULL
		) {
			$type = $parentType;
		}

		return BlockSetting::resolve($type, 'BlockTypeLib')::getEditorOptions($type, $owner);

	}

	/**
	 * Les figures d'un texte posté, et chaque média de chacune, se retrouvent-elles dans le texte
	 * nettoyé (`XmlLib::fromHtml()`) ? Le nettoyage retire sans rien dire une figure que les options du
	 * texte n'acceptent pas, une figure sans `data-interactive` ou restée vide, un média qui n'est pas
	 * une image complète sous `figureOnlyImage`, une image sans adresse web : une photo perdue sans le
	 * savoir est un défaut, d'où le refus de `Block::content.figure` et de `Lesson::content.figure`.
	 * La légende ne se compte pas : une légende mal placée qui tombe laisse l'image. Ce qui n'est pas
	 * une chaîne revient au cast, qui le juge.
	 */
	public static function keepsFigures(mixed $html, ?string $xml): bool {

		if(is_string($html) === FALSE) {
			return TRUE;
		}

		return (self::countFigures($html, TRUE) === self::countFigures($xml, FALSE));

	}

	/**
	 * Les figures et leurs médias, sous le nom que chaque côté leur donne : un média posté est un
	 * `div` enfant de la figure, comme le compte `XmlLib::cleanFigureNode()`, un média enregistré tout
	 * enfant qui n'est pas la légende. Le texte posté se lit comme `fromHtml()` le lit, enveloppé.
	 */
	private static function countFigures(?string $content, bool $posted): array {

		if($content === NULL or $content === '') {
			return [0, 0];
		}

		$dom = new \DOMDocument();

		$loaded = $posted ?
			$dom->loadHTML('<?xml version="1.0" encoding="UTF-8"?><main>'.$content.'</main>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING) :
			$dom->loadXML($content, LIBXML_NOERROR | LIBXML_NOWARNING);

		if($loaded === FALSE) {
			return [0, 0];
		}

		$figures = 0;
		$medias = 0;

		foreach($dom->getElementsByTagName('figure') as $nodeFigure) {

			$figures++;

			foreach($nodeFigure->childNodes as $node) {

				if($node instanceof \DOMElement === FALSE) {
					continue;
				}

				if($posted ? ($node->nodeName === 'div') : ($node->nodeName !== 'figcaption')) {
					$medias++;
				}

			}

		}

		return [$figures, $medias];

	}

	/**
	 * La variante d'un bloc qui naît sans en avoir choisi : la première de son type, ou aucune.
	 */
	private static function getDefaultVariant(string $type): ?string {

		$variants = BlockSetting::resolve($type, 'BlockTypeLib')::getVariants($type);

		return ($variants === []) ? NULL : $variants[0];

	}

	/**
	 * Un bloc porte-t-il la variante qu'un seul de sa fratrie peut porter (`getVariantUnique()`) ?
	 */
	private static function hasVariantUnique(Block $e): bool {

		$variantUnique = BlockSetting::resolve($e['type'], 'BlockTypeLib')::getVariantUnique($e['type']);

		return (
			$variantUnique !== NULL and
			$e['variant'] === $variantUnique
		);

	}

	/**
	 * Pose sur un bloc de l'éditeur ce que son formulaire demande : les options d'éditeur, les entrées
	 * que son « + » propose (`choices`, celles de l'usage au premier niveau, celles du parent pour un
	 * enfant), ses variantes, si elles sont une forme fixée que sa barre ne change pas (`variantFixed`),
	 * et les types de ses enfants (`childTypes`), que le « + » d'un parent ajoute. Chaque
	 * bloc lu porte son formulaire, prêt à s'ouvrir sans requête (`BlockUi::getItem()`), donc chaque
	 * bloc rendu dans l'éditeur passe par ici, enfants compris.
	 * Un enfant y reçoit aussi le type de son parent (`parentType`), qui décide de sa forme : une
	 * étape, un pli, un onglet ou un chiffre.
	 *
	 * `full` dit qu'un parent porte autant d'enfants que son type en accepte : ni son « + » ni la copie
	 * d'un de ses enfants ne s'affichent, que `Block::type.full` et `duplicate()` refuseraient. Un
	 * enfant le reçoit de son parent. Il se compte sur `cBlock`, que l'éditeur rend en entier, comme
	 * `last`, qui retire à un enfant la flèche qui le sortirait de sa fratrie : un enfant se rend
	 * toujours avec son parent entier (`block.v.php`).
	 *
	 * `planOnly` dit qu'un Accordéon ou des Onglets d'un seul volet tiennent sur une rangée du plan, celle
	 * du parent, nommée du titre du volet (`BlockUi::getPlanRow()`). `planRow` dit qu'un bloc a sa rangée :
	 * au premier niveau, sous une liste d'étapes et dans un conteneur, sauf ce volet seul. Un bloc qui en a
	 * une y trouve ses gestes, que sa barre ne garde que là où le plan se masque (`BlockUi::getTools()`).
	 * `panelEnd` est le dernier volet d'un Accordéon ou d'Onglets, après lequel le « + » de leur rangée pose
	 * le suivant (`BlockUi::getPlanMenu()`).
	 *
	 * `$types` sont ceux que l'objet propose au premier niveau (`getTypesByOwner()` de l'usage), lus une
	 * fois par la page pour tous les blocs qu'elle rend.
	 */
	public static function fillEditor(Block $eBlock, array $types, Block $eBlockParent = new Block()): void {

		$eBlock['editorOptions'] = self::getEditorOptions($eBlock['owner'], $eBlock['type'], $eBlockParent->empty() ? NULL : $eBlockParent['type']);
		$eBlock['placed'] = self::isPlaced($eBlock);
		$eBlock['variants'] = BlockSetting::resolve($eBlock['type'], 'BlockTypeLib')::getVariants($eBlock['type']);
		$eBlock['variantFixed'] = BlockSetting::resolve($eBlock['type'], 'BlockTypeLib')::isVariantFixed($eBlock['type']);
		$eBlock['childTypes'] = self::getTypesByParent($eBlock['type'], $types);
		$eBlock['childChoices'] = self::getChoices($eBlock['childTypes']);
		$eBlock['container'] = BlockSetting::resolve($eBlock['type'], 'BlockTypeLib')::isContainer($eBlock['type']);
		$eBlock['hasBody'] = (BlockSetting::resolve($eBlock['type'], 'BlockTypeLib')::getChildrenScope($eBlock['type']) !== NULL);
		$eBlock['planOnly'] = (
			in_array($eBlock['type'], [BlockTypeLib::ACCORDION, BlockTypeLib::TABS], TRUE) and
			$eBlock['cBlock']->count() === 1
		);

		// Le volet neuf d'un Accordéon ou d'Onglets, ajouté depuis la rangée du parent, se pose après le dernier.
		if(in_array($eBlock['type'], [BlockTypeLib::ACCORDION, BlockTypeLib::TABS], TRUE)) {
			$eBlock['panelEnd'] = $eBlock['cBlock']->last()['id'];
		}

		if($eBlockParent->empty()) {
			$eBlock['planRow'] = TRUE;
			$eBlock['choices'] = self::getChoices($types);
			$eBlock['parentType'] = NULL;
			$eBlock['inBody'] = FALSE;
			$childrenMax = BlockSetting::resolve($eBlock['type'], 'BlockTypeLib')::getChildrenMax($eBlock['type']);
			$eBlock['full'] = (
				$childrenMax !== NULL and
				$eBlock['cBlock']->count() >= $childrenMax
			);
		} else {
			$eBlock['choices'] = self::getChoices(self::getTypesByParent($eBlockParent['type'], $types));
			$eBlock['parentType'] = $eBlockParent['type'];
			$eBlock['parentTitle'] = $eBlockParent['title'];
			$eBlock['inBody'] = (BlockSetting::resolve($eBlockParent['type'], 'BlockTypeLib')::getChildrenScope($eBlockParent['type']) !== NULL);
			$eBlock['full'] = $eBlockParent['full'];
			$eBlock['last'] = ($eBlock['position'] === $eBlockParent['cBlock']->count() - 1);
			$eBlock['planRow'] = (
				$eBlockParent['type'] === BlockTypeLib::STEPS or
				($eBlockParent['container'] and $eBlockParent['planOnly'] === FALSE)
			);
		}

		// Les « + » d'un corps de Sous-section, celui de tête et celui de chaque bloc, dont le dernier la
		// termine, offrent aussi une Sous-section : elle naît à côté de celle-ci, dans la Section
		// (`BlockUi::getInsert()`), et non dans son corps.
		if($eBlock['type'] === BlockTypeLib::SUBSECTION) {
			$eBlock['childChoices'] = self::getChoices([BlockTypeLib::SUBSECTION]) + $eBlock['childChoices'];
		} else if($eBlock['parentType'] === BlockTypeLib::SUBSECTION) {
			$eBlock['choices'] = self::getChoices([BlockTypeLib::SUBSECTION]) + $eBlock['choices'];
		}

		if($eBlock['type'] === BlockTypeLib::STEPS) {
			self::fillSteps($eBlock['cBlock']);
		}

		foreach($eBlock['cBlock'] as $eBlockChild) {
			self::fillEditor($eBlockChild, $types, $eBlock);
		}

	}

	/**
	 * Ce que le plan et les gestes d'une liste d'étapes disent de chaque élément (`BlockUi::getPlanSteps()`) :
	 * le numéro de son étape, le rang d'une sous-étape sous elle (0 pour « a. »), le nombre de sous-étapes
	 * d'une étape, et le dernier élément de l'étape (`stepEnd`), après lequel une étape neuve se pose. Le
	 * nom d'une rangée est le titre de l'étape, le texte lu d'une sous-étape, qui n'a pas de titre.
	 */
	private static function fillSteps(\Collection $cBlock): void {

		$number = 0;
		$eBlockStep = new Block();
		$cBlockGroup = new \Collection();

		$close = function() use(&$eBlockStep, &$cBlockGroup): void {

			if($eBlockStep->empty()) {
				return;
			}

			$eBlockStep['substepCount'] = $cBlockGroup->count() - 1;
			$end = $cBlockGroup->last()['id'];

			foreach($cBlockGroup as $eBlockGroup) {
				$eBlockGroup['stepEnd'] = $end;
			}

		};

		foreach($cBlock as $eBlock) {

			if($eBlock['type'] === BlockTypeLib::ITEM) {

				$close();

				$eBlockStep = $eBlock;
				$cBlockGroup = new \Collection([$eBlock['id'] => $eBlock]);
				$number++;

				$eBlock['planName'] = $eBlock['title'];
				$eBlock['substepIndex'] = NULL;

			} else {

				$eBlock['planName'] = $eBlock->getVisibleText();
				$eBlock['substepIndex'] = $cBlockGroup->count() - 1;
				$cBlockGroup[$eBlock['id']] = $eBlock;

			}

			$eBlock['stepNumber'] = $number;

		}

		$close();

	}

	/**
	 * L'arbre d'un objet : les blocs de premier niveau, chacun portant ses enfants dans `cBlock`, dans
	 * l'ordre de leur fratrie.
	 */
	public static function getByOwnerAndReference(string $owner, int $reference): \Collection {

		$cBlock = self::buildTree(self::getFlat($owner, $reference));

		self::fillFormerSections($cBlock);

		return $cBlock;

	}

	/**
	 * Un bloc relu avec toute sa descendance, pour les réponses qui le rendent.
	 */
	public static function getWithChildren(int $id): Block {

		$eBlock = self::getById($id);

		if($eBlock->empty()) {
			return $eBlock;
		}

		$eBlock = self::getSubtree($eBlock);

		if($eBlock->notEmpty()) {
			self::fillFormerSections(new \Collection([$eBlock['id'] => $eBlock]));
		}

		return $eBlock;

	}

	/**
	 * Une Section écrite avant son fond et la forme de son surtitre se lit dans la forme que leurs
	 * reprises lui écrivent (`FORMER_SECTION_VARIANT`, `FORMER_SECTION_KICKER_STYLE`). Ces reprises,
	 * `migration/2026-11-12-block-section-fond` et `2026-11-13-block-section-surtitre`, appellent ce Lib
	 * (`fillSectionsVariant()`, `fillSectionsKickerStyle()`) : elles ne se jouent qu'après le déploiement
	 * du code, dont les écrans se lisent entre les deux. Rien n'est écrit. Seules les entrées de lecture
	 * l'appellent, jamais `buildTree()` : une copie d'objet (`duplicate()`,
	 * `duplicateByOwnerAndReference()`) recopie la base telle quelle, et la reprise des conteneurs
	 * reconnaît une Section d'avant à sa variante vide (`getObjectsToConvert()`). Une base qui a joué les
	 * deux reprises n'a plus de Section dans ce cas, aucune écriture n'en produisant
	 * (`Block::variant.allowed`, `BlockTypeLib::castSection()`).
	 *
	 * À RETIRER, avec ses deux appels et `test/BlockFormerSection.t.php`, dans le premier push qui suit
	 * le passage des deux reprises en production, `data/upgrade:status` les disant jouées. Les constantes
	 * restent : les reprises, gardées pour toujours, les écrivent.
	 */
	private static function fillFormerSections(\Collection $cBlock): void {

		foreach($cBlock as $eBlock) {

			if($eBlock['type'] === BlockTypeLib::SECTION) {

				if($eBlock['variant'] === NULL) {
					$eBlock['variant'] = self::FORMER_SECTION_VARIANT;
				}

				$eBlock['settings'] = $eBlock['settings'] + ['kickerStyle' => self::FORMER_SECTION_KICKER_STYLE];

			}

			self::fillFormerSections($eBlock['cBlock']);

		}

	}

	/**
	 * Le parent d'un bloc, relu en base, ou un bloc vide pour un bloc de premier niveau.
	 */
	public static function getParent(Block $e): Block {

		if($e['parent']->empty()) {
			return new Block();
		}

		return self::getById($e['parent']['id']);

	}

	/**
	 * Un parent qui porte déjà autant d'enfants que son type en accepte (`getChildrenMax()`) : il refuse
	 * un enfant de plus, posé ou copié. Un bloc de premier niveau n'a pas de parent, donc pas de borne.
	 */
	public static function isFull(Block $eBlockParent): bool {

		if($eBlockParent->empty()) {
			return FALSE;
		}

		$eBlockParent->expects(['type']);

		$childrenMax = BlockSetting::resolve($eBlockParent['type'], 'BlockTypeLib')::getChildrenMax($eBlockParent['type']);

		if($childrenMax === NULL) {
			return FALSE;
		}

		$eBlockParent->expects(['owner', 'reference']);

		// Un modèle neuf : l'appel vient d'une étape de `build()`, qui peut tomber pendant qu'une requête
		// se compose sur le singleton, et le compte la consommerait avec la sienne.
		// Une lecture verrouillée : sous le verrou de l'objet, elle rend la dernière version validée, et non
		// l'instantané que la transaction a pris à sa première lecture. Le parent existe, et son objet a des
		// lignes : la lecture ne pose pas de verrou d'intervalle.
		return (
			new BlockModel()
				->whereOwner($eBlockParent['owner'])
				->whereReference($eBlockParent['reference'])
				->whereParent($eBlockParent)
				->option('for-update')
				->count() >= $childrenMax
		);

	}

	/**
	 * L'objet porte-t-il déjà sa vidéo, autre que `$eBlockExcept` ? Il n'en porte qu'une
	 * (`Block::url.video`), à laquelle les instants de ses étapes se rapportent.
	 */
	public static function hasVideo(string $owner, int $reference, Block $eBlockExcept = new Block()): bool {

		// Un modèle neuf, pour la même raison que `isFull()` : l'appel vient d'une étape de `build()`.
		return new BlockModel()
			->whereOwner($owner)
			->whereReference($reference)
			->whereType(BlockTypeLib::VIDEO)
			->whereId('!=', $eBlockExcept, if: $eBlockExcept->notEmpty())
			->exists();

	}

	/**
	 * Un autre bloc de l'objet que `$eBlockExcept` porte-t-il déjà cette ancre ? Elle ne vise qu'un
	 * bloc de son objet, quel qu'en soit le type (`Block::anchor.duplicate`).
	 */
	public static function hasAnchor(string $owner, int $reference, string $anchor, Block $eBlockExcept = new Block()): bool {

		// Un modèle neuf, pour la même raison que `isFull()` : l'appel vient d'une étape de `build()`.
		return new BlockModel()
			->whereOwner($owner)
			->whereReference($reference)
			->whereAnchor($anchor)
			->whereId('!=', $eBlockExcept, if: $eBlockExcept->notEmpty())
			->exists();

	}

	/**
	 * Les Sections nées avant leur réglage de fond n'ont pas de variante, que `Block::variant.allowed`
	 * exige désormais : elles reçoivent la carte, leur forme d'avant. C'est le critère et l'écriture de
	 * la reprise `migration/2026-11-12-block-section-fond`, qui ne date pas les objets : leur rendu ne
	 * change pas. L'écriture est de masse, d'où le tableau de valeurs, et ne porte que sur la variante.
	 */
	public static function countSectionsWithoutVariant(): int {

		return Block::model()
			->whereType(BlockTypeLib::SECTION)
			->whereVariant(NULL)
			->count();

	}

	public static function fillSectionsVariant(): int {

		return Block::model()
			->whereType(BlockTypeLib::SECTION)
			->whereVariant(NULL)
			->update(['variant' => self::FORMER_SECTION_VARIANT]);

	}

	/**
	 * Les Sections nées avant la forme de leur surtitre n'ont pas la clé `kickerStyle` dans `settings`,
	 * que `Block::getKickerStyle()` lit : elles reçoivent le texte, leur forme d'avant. C'est le critère
	 * et l'écriture de la reprise `migration/2026-11-13-block-section-surtitre`, qui ne date pas les
	 * objets : leur rendu ne change pas. L'écriture est de masse, d'où le tableau de valeurs, et ne
	 * pose que la clé, le reste du réglage restant celui de chaque section.
	 */
	public static function countSectionsWithoutKickerStyle(): int {

		return Block::model()
			->whereType(BlockTypeLib::SECTION)
			->where(new \Sql("JSON_CONTAINS_PATH(m1.settings, 'one', '$.kickerStyle') = 0"))
			->count();

	}

	public static function fillSectionsKickerStyle(): int {

		return Block::model()
			->whereType(BlockTypeLib::SECTION)
			->where(new \Sql("JSON_CONTAINS_PATH(m1.settings, 'one', '$.kickerStyle') = 0"))
			->update(['settings' => new \Sql("JSON_SET(settings, '$.kickerStyle', '".self::FORMER_SECTION_KICKER_STYLE."')")]);

	}

	/**
	 * Les objets dont les blocs portent encore une forme d'avant les conteneurs, en paires
	 * `[$owner, $reference]` sans doublon, rangées par usage puis par objet : un `block-item` sous un
	 * Accordéon ou des Onglets, un Encadré qui porte un texte, un bloc de premier niveau autre qu'une
	 * Section qui suit une Section sans variante. C'est le critère unique de la reprise en conteneurs :
	 * son script parcourt ces objets, et la porte des agents en compte le nombre sur le même critère.
	 *
	 * Un bloc de premier niveau suit une Section exprès depuis que les deux se mêlent (décidé le
	 * 2026-11-13), et `data/upgrade` rejoue ce critère à chaque passage : seule une Section sans variante
	 * dit la forme d'avant, aucune écriture du code ne la produisant plus (`Block::variant.allowed`), et
	 * `2026-11-12-block-section-fond` la fermant pour toujours.
	 *
	 * @return list<array{0: string, 1: int}>
	 */
	public static function getObjectsToConvert(): array {

		$cBlockItem = Block::model()
			->select(['owner', 'reference'])
			->whereType(BlockTypeLib::ITEM)
			->whereParent('IN', new BlockModel()
				->select('id')
				->whereType('IN', [BlockTypeLib::ACCORDION, BlockTypeLib::TABS])
				->getSql())
			->group(['owner', 'reference'])
			->getCollection();

		$cBlockCallout = Block::model()
			->select(['owner', 'reference'])
			->whereType(BlockTypeLib::CALLOUT)
			->whereContent('!=', NULL)
			->group(['owner', 'reference'])
			->getCollection();

		$cBlockAfterSection = Block::model()
			->select(['owner', 'reference'])
			->whereParent(new Block())
			->whereType('!=', BlockTypeLib::SECTION)
			->where(new BlockModel()
				->where('s1.owner', new \Sql('m1.owner'))
				->where('s1.reference', new \Sql('m1.reference'))
				->whereParent(new Block())
				->whereType(BlockTypeLib::SECTION)
				->whereVariant(NULL)
				->where('s1.position', '<', new \Sql('m1.position'))
				// La Section d'avant est la dernière avant le bloc : aucune Section à variante entre les deux.
				->where('NOT '.new BlockModel()
					->where('t1.owner', new \Sql('m1.owner'))
					->where('t1.reference', new \Sql('m1.reference'))
					->whereParent(new Block())
					->whereType(BlockTypeLib::SECTION)
					->whereVariant('!=', NULL)
					->where('t1.position', '>', new \Sql('s1.position'))
					->where('t1.position', '<', new \Sql('m1.position'))
					->existsSql('t'))
				->existsSql())
			->group(['owner', 'reference'])
			->getCollection();

		$objects = [];

		foreach([$cBlockItem, $cBlockCallout, $cBlockAfterSection] as $cBlock) {
			foreach($cBlock as $eBlock) {
				$objects[$eBlock['owner'].' '.$eBlock['reference']] = [$eBlock['owner'], $eBlock['reference']];
			}
		}

		usort($objects, fn(array $a, array $b) => $a <=> $b);

		return $objects;

	}

	/**
	 * La reprise des blocs d'un objet en conteneurs, jouée une fois par le script de `migration/` qui les
	 * installe : le volet et l'onglet d'avant (`block-item` sous un Accordéon ou des Onglets) deviennent un
	 * `block-panel`, le texte d'un volet, d'un onglet ou d'un Encadré part dans un Texte qui naît sous lui
	 * au rang 0, et les blocs qui suivent une Section sans variante, que la lecture regroupait sous elle,
	 * deviennent ses enfants, dans leur ordre. Ceux qui suivent une Section qui en a une ont été posés là
	 * par l'éditeur (`getObjectsToConvert()`) et y restent. Les blocs qui précèdent la première Section restent au premier niveau, à
	 * leur rang. Rejouée sur un objet repris, elle ne change rien (`getObjectsToConvert()`).
	 *
	 * Elle ne date pas l'objet (`touch()`) : la leçon de son auteur n'a pas changé, elle s'affiche à
	 * l'identique, et sa date de modification n'a pas à le faire croire.
	 */
	public static function convertToContainers(string $owner, int $reference): void {

		Block::model()->beginTransaction();

			self::lockObject($owner, $reference);

			// Recopiée dans un tableau : la liste se parcourt deux fois, et une `Collection` n'a qu'un curseur.
			$blocks = [];

			foreach(self::getFlatLocked($owner, $reference) as $id => $eBlock) {
				$blocks[$id] = $eBlock;
			}

			foreach($blocks as $eBlock) {

				$parentType = $eBlock['parent']->empty() ? NULL : $blocks[$eBlock['parent']['id']]['type'];

				if(
					$eBlock['type'] === BlockTypeLib::ITEM and
					in_array($parentType, [BlockTypeLib::ACCORDION, BlockTypeLib::TABS], TRUE)
				) {
					self::moveContentToText($eBlock, BlockTypeLib::PANEL);
				} else if(
					$eBlock['type'] === BlockTypeLib::CALLOUT and
					$eBlock['content'] !== NULL
				) {
					self::moveContentToText($eBlock, BlockTypeLib::CALLOUT);
				}

			}

			$position = 0;
			$eBlockSection = new Block();
			$positionInSection = 0;

			foreach($blocks as $eBlock) {

				if($eBlock['parent']->notEmpty()) {
					continue;
				}

				if($eBlock['type'] === BlockTypeLib::SECTION) {

					$eBlockSection = ($eBlock['variant'] === NULL) ? $eBlock : new Block();
					$positionInSection = Block::model()
						->whereOwner($owner)
						->whereReference($reference)
						->whereParent($eBlock)
						->option('for-update')
						->count();

					$eBlock['position'] = $position++;
					parent::update($eBlock, ['position']);

				} else if($eBlockSection->empty()) {

					// Un bloc gardé au premier niveau après une Section reprise remonte des rangs qu'elle a absorbés.
					if($eBlock['position'] !== $position) {
						$eBlock['position'] = $position;
						parent::update($eBlock, ['position']);
					}

					$position++;

				} else {

					$eBlock['parent'] = $eBlockSection;
					$eBlock['position'] = $positionInSection++;
					parent::update($eBlock, ['parent', 'position']);

				}

			}

		Block::model()->commit();

	}

	/**
	 * Le texte d'un bloc devenu conteneur part dans un Texte qui naît sous lui, au rang 0 : aucun de ces
	 * blocs ne portait d'enfant avant la reprise.
	 */
	private static function moveContentToText(Block $e, string $type): void {

		$content = $e['content'];

		$e['type'] = $type;
		$e['content'] = NULL;

		// La variante d'un volet est sa sorte, qu'un volet d'avant n'avait pas.
		if($type === BlockTypeLib::PANEL) {
			$e['variant'] = BlockTypeLib::PLAIN;
		}

		// Sans build(), décidé le 2026-11-16 : il jugerait le type et la variante contre la place du bloc et
		// repasserait le texte par `fromHtml()`. Le type et la variante sont ceux que la reprise pose, le
		// texte part à NULL, et `fromHtml()` lit le HTML que poste l'éditeur, pas la forme enregistrée.
		parent::update($e, ['type', 'variant', 'content']);

		if($content !== NULL) {

			// Sans build(), décidé le 2026-11-16 : il repasserait `content` par `fromHtml()`, qui ne relit pas
			// la forme enregistrée, et jugerait le Texte contre sa place. Le texte recopié est celui que son
			// dépôt a déjà jugé, et ce Texte est le seul enfant que la reprise donne à un conteneur qui n'en
			// avait aucun.
			parent::create(new Block([
				'owner' => $e['owner'],
				'reference' => $e['reference'],
				'parent' => $e,
				'type' => BlockTypeLib::TEXT,
				'variant' => NULL,
				'title' => NULL,
				'content' => $content,
				'media' => NULL,
				'url' => NULL,
				'settings' => [],
				'anchor' => NULL,
				'position' => 0,
			]));

		}

	}

	/**
	 * Les blocs d'un objet, ou de plusieurs objets en une requête quand `$reference` en est la liste,
	 * à plat, rangés par position : l'arbre d'un objet se rebâtit dessus (`buildTree()`), et la copie
	 * comme la suppression d'un objet entier les traitent un par un.
	 */
	private static function getFlat(string $owner, int|array $reference): \Collection {

		return Block::model()
			->select(Block::getSelection())
			->whereOwner($owner)
			->whereReference(is_array($reference) ? 'IN' : '=', $reference)
			->sort(['position' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Un bloc et toute sa descendance, lus en une requête : l'objet entier à plat, dont l'arbre se
	 * rebâtit (`buildTree()`), plutôt qu'une requête par parent. Vide si le bloc n'est plus dans son objet.
	 */
	private static function getSubtree(Block $e): Block {

		$e->expects(['owner', 'reference']);

		$cBlockFlat = self::getFlatLocked($e['owner'], $e['reference']);

		self::buildTree($cBlockFlat);

		return $cBlockFlat->offsetExists($e['id']) ? $cBlockFlat[$e['id']] : new Block();

	}

	/**
	 * Les blocs d'un objet qui a des lignes, lus verrouillés : sous le verrou de l'objet (`lockObject()`),
	 * une lecture verrouillée rend la dernière version validée, et non l'instantané que la transaction a
	 * pris à sa première lecture. Un bloc posé pendant que la transaction attendait le verrou en fait partie.
	 */
	private static function getFlatLocked(string $owner, int $reference): \Collection {

		return Block::model()
			->select(Block::getSelection())
			->whereOwner($owner)
			->whereReference($reference)
			->sort(['position' => SORT_ASC, 'id' => SORT_ASC])
			->option('for-update')
			->getCollection(index: 'id');

	}

	/**
	 * Chaque bloc reçoit ses enfants dans `cBlock`, à toute profondeur, dans l'ordre de la liste, qui
	 * est celui de leur fratrie. La liste est recopiée dans un tableau avant d'être parcourue deux fois :
	 * une `Collection` n'a qu'un curseur.
	 */
	private static function buildTree(\Collection $cBlockFlat): \Collection {

		$blocks = [];

		foreach($cBlockFlat as $id => $eBlock) {
			$blocks[$id] = $eBlock;
		}

		$children = [];

		foreach($blocks as $eBlock) {

			if($eBlock['parent']->notEmpty()) {
				$children[$eBlock['parent']['id']][$eBlock['id']] = $eBlock;
			}

		}

		$cBlock = new \Collection();

		foreach($blocks as $eBlock) {

			$eBlock['cBlock'] = new \Collection($children[$eBlock['id']] ?? []);

			if($eBlock['parent']->empty()) {
				$cBlock[$eBlock['id']] = $eBlock;
			}

		}

		return $cBlock;

	}

	/**
	 * Les blocs qu'un lecteur voit : ceux qui ont quelque chose à montrer. Une leçon dont l'auteur a
	 * vidé le seul texte se lit alors comme une leçon sans contenu, et non comme une page blanche.
	 *
	 * L'instant d'une étape mène à la vidéo de son objet : sans vidéo à lire, il ne mène nulle part, et
	 * la lecture le retire. Les repères de sa capture restent (`BlockTypeLib::castItem()`).
	 */
	public static function getReadable(string $owner, int $reference): \Collection {
		return self::filterReadable(self::getByOwnerAndReference($owner, $reference));
	}

	/**
	 * Les blocs lisibles de plusieurs objets, en une requête pour toute la liste, rangés par objet :
	 * chaque référence demandée a sa collection, vide quand l'objet n'a rien à montrer. La règle est
	 * celle de `getReadable()`, qui juge un bloc sur ses enfants (`BlockTypeLib::isEmpty()`) : l'arbre
	 * de chaque objet se rebâtit avant le filtre.
	 */
	public static function getReadableReferences(string $owner, array $references): array {

		$readable = [];

		foreach($references as $reference) {
			$readable[$reference] = new \Collection();
		}

		if($references === []) {
			return $readable;
		}

		$cBlockFlat = self::getFlat($owner, $references);

		$flat = [];

		foreach($cBlockFlat as $id => $eBlock) {
			$flat[$eBlock['reference']][$id] = $eBlock;
		}

		foreach($flat as $reference => $blocks) {
			$readable[$reference] = self::getReadableFromFlat(new \Collection($blocks));
		}

		return $readable;

	}

	/**
	 * Les blocs lisibles d'un objet dont la liste à plat est déjà chargée, sans requête : c'est la
	 * forme qu'une sélection rend (`delegateByOwner()`), indexée par id de bloc comme l'attend
	 * l'arbre. L'arbre se bâtit sur les éléments reçus, qui en gardent les enfants.
	 */
	public static function getReadableFromFlat(\Collection $cBlockFlat): \Collection {

		$cBlock = self::buildTree($cBlockFlat);

		self::fillFormerSections($cBlock);

		return self::filterReadable($cBlock);

	}

	private static function filterReadable(\Collection $cBlockTree): \Collection {

		$cBlock = self::filterContent($cBlockTree);

		if(self::hasType($cBlock, BlockTypeLib::VIDEO) === FALSE) {
			self::removeAt($cBlock);
		}

		return $cBlock;

	}

	/**
	 * Les blocs qui ont quelque chose à montrer, et sous chacun les siens, à toute profondeur.
	 */
	private static function filterContent(\Collection $cBlock): \Collection {

		$cBlockReadable = $cBlock->find(fn(Block $eBlock) => BlockSetting::resolve($eBlock['type'], 'BlockTypeLib')::isEmpty($eBlock) === FALSE);

		foreach($cBlockReadable as $eBlock) {
			$eBlock['cBlock'] = self::filterContent($eBlock['cBlock']);
		}

		return $cBlockReadable;

	}

	private static function hasType(\Collection $cBlock, string $type): bool {

		foreach($cBlock as $eBlock) {

			if(
				$eBlock['type'] === $type or
				self::hasType($eBlock['cBlock'], $type)
			) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * L'instant de chaque étape, à toute profondeur, retiré d'un objet qui n'a pas de vidéo où le lire.
	 */
	private static function removeAt(\Collection $cBlock): void {

		foreach($cBlock as $eBlock) {

			if(BlockTypeLib::isItem($eBlock['type'])) {

				$settings = $eBlock['settings'];
				unset($settings['at']);

				$eBlock['settings'] = $settings;

			}

			self::removeAt($eBlock['cBlock']);

		}

	}

	/**
	 * Les blocs de chaque objet d'une liste, à plat, en une requête pour toute la liste, à poser dans une
	 * sélection : `'cBlock' => BlockLib::delegateByOwner($owner)`. Un modèle neuf, et
	 * pas `Block::model()` : la sélection qui le porte est lue plus tard, par une autre requête, et
	 * le modèle singleton aurait été consommé entre-temps.
	 */
	public static function delegateByOwner(string $owner): BlockModel {

		return new BlockModel()
			->select(Block::getSelection())
			->whereOwner($owner)
			->sort(['position' => SORT_ASC, 'id' => SORT_ASC])
			->delegateCollection('reference', 'id');

	}

	/**
	 * Les blocs texte d'un objet mis bout à bout, sous une seule enveloppe `<main>` : c'est ce que
	 * l'API rend pour le contenu d'une leçon. Chaque bloc porte sa propre enveloppe, que la
	 * concaténation brute répéterait, et un XML à plusieurs racines ne se relit pas.
	 */
	public static function getText(\Collection $cBlock): ?string {

		$parts = [];

		// Les textes d'une Section en font partie : elle ne faisait que les regrouper avant de les porter.
		foreach($cBlock as $eBlock) {

			if(
				$eBlock['type'] === BlockTypeLib::TEXT and
				$eBlock['content'] !== NULL
			) {
				$parts[] = preg_replace('/^<main>(.*)<\/main>$/s', '$1', $eBlock['content']);
			} else if($eBlock['type'] === BlockTypeLib::SECTION) {

				$text = self::getText($eBlock['cBlock']);

				if($text !== NULL) {
					$parts[] = preg_replace('/^<main>(.*)<\/main>$/s', '$1', $text);
				}

			}

		}

		if($parts === []) {
			return NULL;
		}

		return '<main>'.implode('', $parts).'</main>';

	}

	/**
	 * Les objets d'un usage dont un bloc porte `$search` dans son titre ou son texte, sans égard à la
	 * casse ni aux accents, avec l'extrait d'un bloc qui le porte, au premier niveau d'abord, dans
	 * l'ordre de la page : `reference => extrait`, dans l'ordre de `$references`, qui bornent la lecture.
	 *
	 * La requête choisit les blocs en `LIKE` sous `utf8mb4_0900_ai_ci`, la colonne étant en
	 * `utf8mb4_bin`, qui distingue « Rapprochement » de « rapprochement ». Elle lit le HTML de
	 * l'éditeur, adresses et attributs compris, qu'aucun lecteur ne voit : chaque bloc retenu est donc
	 * relu sans balises, et seul celui dont le texte visible porte la recherche est gardé. Le réglage
	 * d'un bloc (`settings`, les cases d'un tableau) n'est pas lu, sa forme dépendant d'un type que le
	 * moteur ne connaît pas.
	 *
	 * Les motifs viennent de `getSearchLike()`, la relecture par `fold()` tranchant derrière. En mot entier
	 * (`$word`), la relecture ne garde que le texte qui porte la recherche comme un mot (`find()`).
	 */
	public static function search(string $owner, array $references, string $search, bool $word = FALSE): array {

		$search = trim(preg_replace('/\s+/u', ' ', $search));
		$needle = self::fold($search);

		if(
			$references === [] or
			$needle === ''
		) {
			return [];
		}

		$conditions = [];

		foreach(self::getSearchLike($search) as $like) {

			$pattern = Block::model()->format($like);

			$conditions[] = 'm1.title COLLATE utf8mb4_0900_ai_ci LIKE '.$pattern;
			$conditions[] = 'm1.content COLLATE utf8mb4_0900_ai_ci LIKE '.$pattern;

		}

		$cBlock = Block::model()
			->select('reference', 'title', 'content')
			->whereOwner($owner)
			->whereReference('IN', $references)
			->where('('.implode(' OR ', $conditions).')')
			->sort(['parent' => SORT_ASC, 'position' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$excerpts = [];

		foreach($cBlock as $eBlock) {

			if(array_key_exists($eBlock['reference'], $excerpts)) {
				continue;
			}

			$excerpt = self::getExcerpt($eBlock->getVisibleText(), $needle, $word);

			if($excerpt !== NULL) {
				$excerpts[$eBlock['reference']] = $excerpt;
			}

		}

		$found = [];

		foreach($references as $reference) {

			if(array_key_exists($reference, $excerpts)) {
				$found[$reference] = $excerpts[$reference];
			}

		}

		return $found;

	}

	/**
	 * Les motifs `LIKE` de `$search`, entourés de `%`, dont un texte qui le porte vérifie l'un sous
	 * `utf8mb4_0900_ai_ci`. Un `%`, un `_` ou un `\` de la saisie se cherchent tels quels.
	 *
	 * La collation ne fait valoir ni l'apostrophe droite pour la courbe, ni le trait d'union pour ses
	 * variantes, ni œ pour oe : `LIKE` y voit des caractères distincts, et écarterait le texte avant
	 * sa relecture. Ces signes deviennent donc `_` dans le motif, et un mot qui porte oe ou œ a un
	 * second motif écrit de l'autre façon (même démarche que `\aid\AidLib::getSearchLike()`). Le joker
	 * prend aussi un caractère que la saisie ne porte pas : le motif choisit, la relecture par `fold()`
	 * tranche.
	 *
	 * @return string[]
	 */
	public static function getSearchLike(string $search): array {

		$escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);

		// str_replace() et non une expression en /u, qui rendrait NULL sur une chaîne qui n'est pas
		// de l'UTF-8 valide.
		$like = str_replace(["'", "\u{2018}", "\u{2019}", '-', "\u{2010}", "\u{2011}", "\u{2012}", "\u{2013}", "\u{2014}"], '_', $escaped);

		return array_map(
			fn(string $variant) => '%'.$variant.'%',
			array_values(array_unique([
				$like,
				str_ireplace(['oe', 'ae'], ['œ', 'æ'], $like),
				str_replace(['œ', 'Œ', 'æ', 'Æ'], ['oe', 'oe', 'ae', 'ae'], $like),
			]))
		);

	}

	/**
	 * La forme sous laquelle une recherche compare deux textes : en minuscules, sans accents ni
	 * ligatures (« Œuvre » rend « oeuvre »), l'apostrophe courbe rendue droite. Elle va plus loin que la
	 * collation que lit `search()`, dont le motif s'élargit en conséquence.
	 */
	public static function fold(string $text): string {

		static $transliterator = NULL;

		$transliterator ??= \Transliterator::createFromRules(':: Any-Latin; :: Latin-ASCII; :: Lower;', \Transliterator::FORWARD);

		return $transliterator->transliterate($text);

	}

	/**
	 * `$text` découpé en segments `['text' => …, 'mark' => bool]`, chaque occurrence de `$needle`, déjà ramenée à
	 * `fold()`, dans un segment marqué, le reste autour en segments simples : la vue encode chaque segment et entoure
	 * les marqués. Un texte qui ne la porte pas rend un seul segment simple. En mot entier (`$word`), seules les
	 * occurrences que `find()` retient se marquent.
	 *
	 * @return list<array{text: string, mark: bool}>
	 */
	public static function getMarks(string $text, string $needle, bool $word = FALSE): array {

		$chars = mb_str_split($text);
		[$folded, $offsets] = self::foldChars($chars);

		$segments = [];
		$from = 0;
		$position = 0;

		while(($found = self::find($folded, $needle, $position, $word)) !== NULL) {

			[$position, $length] = $found;

			$start = $offsets[$position];
			$end = $offsets[$position + $length - 1] + 1;
			$position += $length;

			// Une ligature qui se replie en deux lettres (« œ ») peut porter la fin d'une occurrence et le début de la
			// suivante : le caractère reste dans la première.
			if($start < $from) {
				continue;
			}

			if($start > $from) {
				$segments[] = ['text' => implode('', array_slice($chars, $from, $start - $from)), 'mark' => FALSE];
			}

			$segments[] = ['text' => implode('', array_slice($chars, $start, $end - $start)), 'mark' => TRUE];
			$from = $end;

		}

		if($from < count($chars)) {
			$segments[] = ['text' => implode('', array_slice($chars, $from)), 'mark' => FALSE];
		}

		return $segments;

	}

	/**
	 * La place de la première occurrence de `$needle` dans `$folded`, tous deux ramenés à `fold()`, à partir de
	 * `$offset`, et sa longueur, en caractères ; `NULL` sans occurrence. En mot entier (`$word`), elle ne se prend ni
	 * au milieu ni au début d'un mot plus long, et peut porter le s ou le x d'un pluriel : « tenir » ne se trouve pas
	 * dans « obtenir », ni « sous » dans « souscrire », et « vente » se trouve dans « ventes ».
	 *
	 * @return array{0: int, 1: int}|null
	 */
	public static function find(string $folded, string $needle, int $offset = 0, bool $word = FALSE): ?array {

		if($needle === '') {
			return NULL;
		}

		if($word === FALSE) {

			$position = mb_strpos($folded, $needle, $offset);

			return ($position === FALSE) ? NULL : [$position, mb_strlen($needle)];

		}

		// preg_match() compte en octets, la recherche en caractères.
		if(preg_match('/(?<![a-z0-9])'.preg_quote($needle, '/').'[sx]?(?![a-z0-9])/u', $folded, $match, PREG_OFFSET_CAPTURE, strlen(mb_substr($folded, 0, $offset))) !== 1) {
			return NULL;
		}

		return [mb_strlen(substr($folded, 0, $match[0][1])), mb_strlen($match[0][0])];

	}

	/**
	 * Les caractères de `$chars` ramenés à `fold()` un à un, et pour chaque caractère replié la place du caractère
	 * d'origine : une ligature qui en donne deux (« œ ») ne décale pas ce qui suit.
	 *
	 * @return array{0: string, 1: list<int>}
	 */
	private static function foldChars(array $chars): array {

		$folded = '';
		$offsets = [];

		// Un texte n'emploie que quelques dizaines de caractères distincts : chacun ne passe qu'une fois
		// par la translittération, qui coûte à chaque appel.
		$charsFolded = [];

		foreach($chars as $index => $char) {

			$charsFolded[$char] ??= mb_str_split(self::fold($char));

			foreach($charsFolded[$char] as $charFolded) {
				$folded .= $charFolded;
				$offsets[] = $index;
			}

		}

		return [$folded, $offsets];

	}

	/**
	 * Le passage de `$text` autour de la première occurrence de `$needle`, déjà ramenée à `fold()`,
	 * coupé à un mot de chaque côté, ou `NULL` si le texte ne la porte pas, repérée comme dans `getMarks()`.
	 */
	public static function getExcerpt(string $text, string $needle, bool $word = FALSE): ?string {

		$chars = mb_str_split($text);
		[$folded, $offsets] = self::foldChars($chars);

		$found = self::find($folded, $needle, 0, $word);

		if($found === NULL) {
			return NULL;
		}

		[$position, $needleLength] = $found;

		$length = count($chars);

		$start = $offsets[$position];
		$end = $offsets[$position + $needleLength - 1] + 1;

		$from = max(0, $start - BlockSetting::SEARCH_EXCERPT_AROUND);
		$to = min($length, $end + BlockSetting::SEARCH_EXCERPT_AROUND);

		// L'extrait se coupe à un mot entier, dans la seule marge : un mot plus long qu'elle se coupe
		// en son milieu plutôt que d'emporter le texte cherché. `Block::getVisibleText()` ne laisse que des
		// espaces simples entre les mots.
		if($from > 0) {

			$space = array_search(' ', array_slice($chars, $from, $start - $from), TRUE);

			if($space !== FALSE) {
				$from += $space + 1;
			}

		}

		if($to < $length) {

			$spaces = array_keys(array_slice($chars, $end, $to - $end), ' ', TRUE);

			if($spaces !== []) {
				$to = $end + end($spaces);
			}

		}

		return ($from > 0 ? '…' : '').implode('', array_slice($chars, $from, $to - $from)).($to < $length ? '…' : '');

	}

	/**
	 * Le bloc se range dans sa fratrie juste après `eBlockAfter`, juste avant `eBlockBefore`, ou en
	 * dernier sans l'un ni l'autre. `eBlockBefore` ne sert qu'au « + » de tête, qui n'a pas de bloc avant
	 * lui : un `eBlockAfter` vide veut déjà dire « en dernier », il ne peut pas vouloir dire aussi « en
	 * tête ». Les suivants descendent d'un rang dans la même transaction, pour que les rangs restent
	 * contigus.
	 *
	 * Un parent naît avec sa première étape, qui prend ce que le formulaire a écrit (`title`,
	 * `content`) et naît sur la première variante de son propre type : les deux lignes s'écrivent dans
	 * la même transaction, et l'objet n'est daté qu'une fois. Un bloc qui naît sur la variante unique
	 * de son type la retire à ses frères (`resetSiblingsVariant()`).
	 */
	public static function create(Block $e): void {

		$e->expects(['owner', 'reference', 'type']);

		foreach(['eBlockAfter', 'eBlockBefore', 'parent'] as $property) {

			if($e->offsetExists($property) === FALSE) {
				$e[$property] = new Block();
			}

		}

		// La variante de tout bloc créé est lue par `resetSiblingsVariant()`, et un type sans variante
		// n'en construit pas : le défaut se pose sans écraser ce que `build()` a construit.
		$e->add(['variant' => self::getDefaultVariant($e['type'])]);

		// Le réglage aussi, que le rendu lit clé par clé (le surtitre d'une Section, sa forme) : un bloc
		// construit à la main sans réglage reçoit celui d'un bloc neuf de son type (`getNewBlock()`).
		$e->add(['settings' => BlockSetting::resolve($e['type'], 'BlockTypeLib')::getDefaultSettings($e['type'], $e['variant'])]);

		// Le titre et le texte que le bloc passe à ceux avec qui il naît (`getBorn()`) ; un type qui n'en
		// écrit pas ne les construit pas.
		$e->add(['title' => NULL, 'content' => NULL]);

		$cBlockBorn = self::getBorn($e);

		Block::model()->beginTransaction();

			$cBlockLocked = self::lockObject($e['owner'], $e['reference']);

			// Le parent et le voisin ont été lus avant le verrou : ils se relisent sur les lignes tenues,
			// le rang du voisin compris, qu'un geste validé entre-temps a pu changer.
			foreach(['parent', 'eBlockAfter', 'eBlockBefore'] as $property) {

				if($e[$property]->empty()) {
					continue;
				}

				if($cBlockLocked->offsetExists($e[$property]['id']) === FALSE) {

					Block::fail('gone');
					Block::model()->commit();

					return;

				}

				if($property !== 'parent') {
					$e[$property]['position'] = $cBlockLocked[$e[$property]['id']]['position'];
				}

			}

			// Le plafond d'enfants, jugé par `build()` avant le verrou (`Block::type.full`), se rejuge sur les
			// lignes tenues : deux enfants posés au même instant ne le dépassent pas.
			if(self::isFull($e['parent'])) {

				Block::fail('type.full');
				Block::model()->commit();

				return;

			}

			// Un type que l'usage pose une fois par objet (`getTypesPlaced()`) se juge sur les lignes tenues :
			// deux poses au même instant n'en font pas deux.
			if(
				in_array($e['type'], self::getTypesPlaced($e['owner']), TRUE) and
				$cBlockLocked->find(fn(Block $eBlockLocked) => $eBlockLocked['type'] === $e['type'], limit: 1)->notEmpty()
			) {

				Block::fail('type.placed');
				Block::model()->commit();

				return;

			}

			// Une liste d'étapes commence par une étape.
			if(
				self::getParentType($cBlockLocked, $e['parent']) === BlockTypeLib::STEPS and
				self::isStepsOrdered(self::getSiblingTypesWith($cBlockLocked, $e)) === FALSE
			) {

				Block::fail('parent.place');
				Block::model()->commit();

				return;

			}

			// L'index unique de l'ancre départage deux écritures passées toutes deux par
			// `Block::anchor.duplicate`, et refuse la seconde, sur la première écriture de la transaction
			// (`insert()`, `lockObject()`).
			try {
				self::insert($e, $cBlockLocked->notEmpty());
			} catch(\DuplicateException) {

				Block::fail('anchor.duplicate');
				Block::model()->commit();

				return;

			}

			self::resetSiblingsVariant($e);

			// Un bloc qui naît avec un autre est le premier enfant de son parent tout neuf : rang 0.
			foreach($cBlockBorn as $eBlockBorn) {
				self::insert($eBlockBorn, FALSE);
			}

			self::touch($e);

		Block::model()->commit();

	}

	/**
	 * Les blocs avec lesquels un bloc naît, dans l'ordre où ils s'écrivent, chacun sous le précédent : un
	 * parent à liste fixe naît avec son premier enfant, qui prend le titre et le texte du formulaire (les
	 * Étapes et leur première étape, l'Accordéon et son premier volet), et un corps de contenus naît avec
	 * un Texte qui porte le texte du formulaire, s'il y en a un (le volet, l'Encadré). Un Accordéon naît
	 * ainsi avec son volet, et le volet avec son Texte. Le titre et le texte quittent le bloc qui les
	 * passe.
	 */
	private static function getBorn(Block $e): \Collection {

		$cBlockBorn = new \Collection();

		$eBlockParent = $e;

		while(TRUE) {

			/** @var class-string<BlockTypeLib> $typeLib */
			$typeLib = BlockSetting::resolve($eBlockParent['type'], 'BlockTypeLib');
			$children = $typeLib::getChildren($eBlockParent['type']);

			if($children !== []) {

				$eBlockParent->expects(['title', 'content']);

				$eBlockChild = self::getBornBlock($eBlockParent, $children[0], $eBlockParent['title'], $eBlockParent['content']);

				$eBlockParent['title'] = NULL;
				$eBlockParent['content'] = NULL;

			} else if(
				$typeLib::getChildrenScope($eBlockParent['type']) === BlockTypeLib::CONTENTS and
				$eBlockParent['content'] !== NULL
			) {

				$eBlockChild = self::getBornBlock($eBlockParent, BlockTypeLib::TEXT, NULL, $eBlockParent['content']);

				$eBlockParent['content'] = NULL;

			} else {
				return $cBlockBorn;
			}

			$cBlockBorn[] = $eBlockChild;
			$eBlockParent = $eBlockChild;

		}

	}

	private static function getBornBlock(Block $eBlockParent, string $type, ?string $title, ?string $content): Block {

		return new Block([
			'owner' => $eBlockParent['owner'],
			'reference' => $eBlockParent['reference'],
			'parent' => $eBlockParent,
			'type' => $type,
			'variant' => self::getDefaultVariant($type),
			'title' => $title,
			'content' => $content,
			'eBlockAfter' => new Block(),
			'eBlockBefore' => new Block(),
		]);

	}

	/**
	 * L'écriture d'un bloc à son rang, sans la transaction ni la date de l'objet, que porte l'appelant.
	 * La ligne s'écrit avant le décalage des suivants : un refus de l'index (`create()`) ne laisse
	 * ainsi aucun rang décalé à défaire.
	 */
	private static function insert(Block $e, bool $locked = TRUE): void {

		if(
			$e['eBlockAfter']->empty() and
			$e['eBlockBefore']->empty()
		) {

			// Le rang se compte verrouillé, sur un objet qui a des lignes (`lockObject()`) ; un objet vide n'a
			// rien à compter, et une lecture verrouillée y poserait un verrou d'intervalle.
			$e['position'] = $locked ? self::whereSiblings($e)->option('for-update')->count() : 0;

			parent::create($e);

		} else {

			if($e['eBlockAfter']->notEmpty()) {
				$e['position'] = $e['eBlockAfter']['position'] + 1;
			} else {
				$e['position'] = $e['eBlockBefore']['position'];
			}

			parent::create($e);

			// Un tableau de valeurs et non un élément : `update($e)` ajouterait `AND id = <id>` et ne
			// décalerait qu'une ligne.
			self::whereSiblings($e)
				->whereId('!=', $e['id'])
				->wherePosition('>=', $e['position'])
				->update(['position' => new \Sql('position + 1')]);

		}

	}

	/**
	 * La fratrie d'un bloc : le même objet et le même parent, `NULL` au premier niveau
	 * (`whereParent()` d'un élément vide rend `parent IS NULL`).
	 */
	private static function whereSiblings(Block $e): BlockModel {

		return Block::model()
			->whereOwner($e['owner'])
			->whereReference($e['reference'])
			->whereParent($e['parent']);

	}

	/**
	 * `cBlockReset` rend les frères qui ont perdu la variante unique que ce bloc vient de prendre : la
	 * page ne voit que l'élément, `ModulePage` appelant elle-même cette méthode.
	 */
	public static function update(Block $e, array $properties): void {

		$e->expects(['owner', 'reference']);

		$e['cBlockReset'] = new \Collection();

		$e['updatedAt'] = new \Sql('NOW()');
		$properties[] = 'updatedAt';

		Block::model()->beginTransaction();

			if(self::lockObject($e['owner'], $e['reference'])->offsetExists($e['id']) === FALSE) {

				Block::fail('gone');
				Block::model()->commit();

				return;

			}

			// Même départage par l'index de l'ancre qu'à la création (`create()`), sur la première
			// écriture de la transaction.
			try {
				parent::update($e, $properties);
			} catch(\DuplicateException) {

				Block::fail('anchor.duplicate');
				Block::model()->commit();

				return;

			}

			if(in_array('variant', $properties, TRUE)) {
				$e['cBlockReset'] = self::resetSiblingsVariant($e);
			}

			self::touch($e);

		Block::model()->commit();

	}

	/**
	 * Un bloc qui porte la variante unique de son type la retire à ses frères, qui reprennent la
	 * première, une ligne à la fois et dans la transaction de l'appelant. Il n'y en a qu'un à remettre :
	 * deux écritures se suivent sous le verrou de l'objet, et la seconde lit la marque de la première.
	 */
	private static function resetSiblingsVariant(Block $e): \Collection {

		$e->expects(['owner', 'reference', 'parent', 'type', 'variant']);

		if(self::hasVariantUnique($e) === FALSE) {
			return new \Collection();
		}

		$cBlockReset = self::whereSiblings($e)
			->select(['id', 'variant'])
			->whereId('!=', $e['id'])
			->whereVariant($e['variant'])
			->option('for-update')
			->getCollection(index: 'id');

		foreach($cBlockReset as $eBlockReset) {

			$eBlockReset['variant'] = self::getDefaultVariant($e['type']);
			$eBlockReset['updatedAt'] = new \Sql('NOW()');

			Block::model()
				->select('variant', 'updatedAt')
				->update($eBlockReset);

		}

		return $cBlockReset;

	}

	/**
	 * Les suivants de la fratrie remontent d'un rang : la liste reste sans trou, et
	 * `incrementPosition()` trouve toujours le voisin au rang d'à côté. Un parent part avec ses
	 * enfants, et le dernier enfant retiré emporte son parent, qui n'aurait plus rien à montrer ni
	 * aucun formulaire où l'on écrive : tout dans la même transaction.
	 */
	public static function delete(Block $e): void {

		$e->expects(['owner', 'reference', 'parent', 'position']);

		Block::model()->beginTransaction();

			$cBlockLocked = self::lockObject($e['owner'], $e['reference']);

			if($cBlockLocked->offsetExists($e['id']) === FALSE) {

				Block::fail('gone');
				Block::model()->commit();

				return;

			}

			// Le rang et le parent se relisent sur la ligne tenue : `remove()` en décale la fratrie.
			$e['parent'] = $cBlockLocked[$e['id']]['parent'];
			$e['position'] = $cBlockLocked[$e['id']]['position'];

			if($e['type'] === BlockTypeLib::SECTION) {
				self::releaseSection($e);
			}

			// Une étape emporte ses sous-étapes, comme un conteneur ses blocs : laissées, elles passeraient à
			// l'étape d'avant, ou en tête de la liste. La dernière part d'abord, `remove()` resserrant les rangs
			// de ce qui la suit sans toucher à ce qui la précède.
			if($e['type'] === BlockTypeLib::ITEM) {

				foreach(self::getSubsteps($e)->reverse() as $eBlockSubstep) {
					self::remove($eBlockSubstep);
				}

			}

			self::remove($e);

			// Seul un parent à liste fixe naît avec son premier enfant et part avec le dernier : un corps
			// de contenus vidé (un volet) reste, prêt à recevoir.
			if($e['parent']->notEmpty()) {

				$eBlockParent = self::getById($e['parent']['id']);

				if(
					BlockSetting::resolve($eBlockParent['type'], 'BlockTypeLib')::getChildrenScope($eBlockParent['type']) === NULL and
					self::whereSiblings($e)->option('for-update')->count() === 0
				) {
					self::remove($eBlockParent);
				}

			}

			self::touch($e);

		Block::model()->commit();

		\media\BlockItemLib::deleteFiles();

	}

	/**
	 * Retirer une Section ne retire que sa tête : ses blocs se lisent ensuite là où elle les montrait. Si
	 * le bloc de premier niveau juste avant elle est une Section, ils en prolongent le corps, dans leur
	 * ordre ; sinon ils prennent sa place au premier niveau. Le premier niveau n'admet pas de
	 * Sous-section : chacune s'y défait, ses blocs y prennent sa place, et son titre part avec elle. Dans
	 * la transaction de `delete()`, sous le verrou de l'objet.
	 */
	private static function releaseSection(Block $e): void {

		$cBlockChild = Block::model()
			->select(['id', 'parent', 'position', 'type'])
			->whereOwner($e['owner'])
			->whereReference($e['reference'])
			->whereParent($e)
			->sort(['position' => SORT_ASC])
			->option('for-update')
			->getCollection(index: 'id');

		if($cBlockChild->empty()) {
			return;
		}

		$eBlockPrevious = Block::model()
			->select(['id'])
			->whereOwner($e['owner'])
			->whereReference($e['reference'])
			->whereParent(new Block())
			->whereType(BlockTypeLib::SECTION)
			->wherePosition($e['position'] - 1)
			->option('for-update')
			->get();

		if($eBlockPrevious->notEmpty()) {

			$total = Block::model()
				->whereOwner($e['owner'])
				->whereReference($e['reference'])
				->whereParent($eBlockPrevious)
				->option('for-update')
				->count();

			self::moveBlocks($cBlockChild, $eBlockPrevious, $total);

		} else {

			$cBlockSubsection = $cBlockChild->find(fn(Block $eBlock) => $eBlock['type'] === BlockTypeLib::SUBSECTION);

			// Une Sous-section cède sa place à ses blocs, dans l'ordre de lecture.
			$cBlockTop = new \Collection();

			foreach($cBlockChild as $eBlockChild) {

				if($eBlockChild['type'] !== BlockTypeLib::SUBSECTION) {
					$cBlockTop[$eBlockChild['id']] = $eBlockChild;
					continue;
				}

				$cBlockTop->appendCollection(Block::model()
					->select(['id', 'parent', 'position', 'type'])
					->whereOwner($e['owner'])
					->whereReference($e['reference'])
					->whereParent($eBlockChild)
					->sort(['position' => SORT_ASC])
					->option('for-update')
					->getCollection(index: 'id'));

			}

			// Les blocs prennent la place de la Section, qu'elle quitte ensuite (`remove()` resserre les rangs
			// au-delà du sien). Même forme pour la même raison.
			self::whereSiblings($e)
				->wherePosition('>', $e['position'])
				->update(['position' => new \Sql('position + '.$cBlockTop->count())]);

			self::moveBlocks($cBlockTop, new Block(), $e['position'] + 1);

			// Vidées, les Sous-sections partent : elles n'ont plus rien, ni image ni enfant.
			foreach($cBlockSubsection as $eBlockSubsection) {
				parent::delete($eBlockSubsection);
			}

		}

	}

	/**
	 * Des blocs rangés sous `$eBlockParent`, à la suite, à partir de `$position`.
	 */
	private static function moveBlocks(\Collection $cBlock, Block $eBlockParent, int $position): void {

		foreach($cBlock as $eBlock) {

			$eBlock['parent'] = $eBlockParent;
			$eBlock['position'] = $position++;

			Block::model()
				->select('parent', 'position')
				->update($eBlock);

		}

	}

	/**
	 * Les sous-étapes d'une étape : celles qui la suivent dans sa liste, jusqu'à l'étape suivante. Les
	 * rangs se lisent en base, dans la transaction de l'appelant, sous le verrou de l'objet.
	 */
	private static function getSubsteps(Block $e): \Collection {

		$cBlockSibling = self::whereSiblings($e)
			->select(Block::getSelection())
			->wherePosition('>', $e['position'])
			->sort(['position' => SORT_ASC])
			->option('for-update')
			->getCollection();

		$cBlockSubstep = new \Collection();

		foreach($cBlockSibling as $eBlockSibling) {

			if($eBlockSibling['type'] !== BlockTypeLib::SUBSTEP) {
				break;
			}

			$cBlockSubstep[$eBlockSibling['id']] = $eBlockSibling;

		}

		return $cBlockSubstep;

	}

	/**
	 * La descendance est relue sur l'objet et non prise à l'élément : ce sont les lignes en base qui
	 * portent les enfants, quelle que soit la sélection de l'appelant.
	 */
	private static function remove(Block $e): void {

		$e->expects(['media']);

		self::removeDescendants(self::getSubtree($e)['cBlock']);

		self::deleteMediaByBlock($e);
		parent::delete($e);

		// Même raison qu'à la création pour le tableau de valeurs.
		self::whereSiblings($e)
			->wherePosition('>', $e['position'])
			->update(['position' => new \Sql('position - 1')]);

	}

	private static function removeDescendants(\Collection $cBlock): void {

		foreach($cBlock as $eBlock) {

			self::removeDescendants($eBlock['cBlock']);

			self::deleteMediaByBlock($eBlock);
			parent::delete($eBlock);

		}

	}

	/**
	 * Monter ou descendre d'un rang dans sa fratrie, en échangeant avec le voisin. Un autre incrément
	 * n'est pas un geste de l'écran, qui range la liste entière par `updatePositions()` : il est
	 * ignoré, comme dans `product\CategoryLib::incrementPosition()`. Au bout de la fratrie, il n'y a
	 * pas de voisin et rien ne bouge.
	 */
	public static function incrementPosition(Block $e, int $increment): void {

		$e->expects(['owner', 'reference', 'parent', 'position']);

		if(in_array($increment, [-1, 1], TRUE) === FALSE) {
			return;
		}

		Block::model()->beginTransaction();

			$cBlockLocked = self::lockObject($e['owner'], $e['reference']);

			if($cBlockLocked->offsetExists($e['id']) === FALSE) {

				Block::fail('gone');
				Block::model()->commit();

				return;

			}

			// Le voisin se cherche depuis la place que la ligne tenue donne au bloc, pas celle que l'écran a lue.
			$e['parent'] = $cBlockLocked[$e['id']]['parent'];
			$e['position'] = $cBlockLocked[$e['id']]['position'];

			// Une étape s'échange seule : les sous-étapes qu'elle franchit changent d'étape, mais aucune ne passe
			// en tête de la liste (`isStepsOrdered()`).
			$siblings = [];

			foreach($cBlockLocked as $eBlockLocked) {
				if($eBlockLocked['parent']->is($e['parent'])) {
					$siblings[$eBlockLocked['position']] = $eBlockLocked['type'];
				}
			}

			$target = $e['position'] + $increment;

			if(array_key_exists($target, $siblings)) {

				[$siblings[$e['position']], $siblings[$target]] = [$siblings[$target], $siblings[$e['position']]];
				ksort($siblings);

				if(
					self::getParentType($cBlockLocked, $e['parent']) === BlockTypeLib::STEPS and
					self::isStepsOrdered(array_values($siblings)) === FALSE
				) {

					Block::fail('parent.place');
					Block::model()->commit();

					return;

				}

			}

			$eBlockNeighbour = self::whereSiblings($e)
				->select(['id', 'position'])
				->wherePosition($e['position'] + $increment)
				->option('for-update')
				->get();

			if($eBlockNeighbour->notEmpty()) {

				$eBlockNeighbour['position'] = $e['position'];
				$e['position'] += $increment;

				Block::model()
					->select('position')
					->update($eBlockNeighbour);

				Block::model()
					->select('position')
					->update($e);

				self::touch($e);

			}

		Block::model()->commit();

	}

	/**
	 * L'ordre entier du premier niveau d'un objet, depuis le plan de l'écran, qui ne montre pas les
	 * enfants. Une liste qui ne porte pas exactement les blocs de premier niveau a été composée sur un
	 * écran périmé (un bloc ajouté dans un autre onglet) : elle est refusée plutôt que d'écrire des
	 * rangs faux.
	 */
	public static function updatePositions(string $owner, int $reference, array $ids): void {

		// La liste se juge sur les blocs relus sous le verrou : un bloc ajouté ou retiré entre-temps la rend
		// périmée.
		Block::model()->beginTransaction();

			$cBlock = self::lockObject($owner, $reference)->find(fn(Block $eBlock) => $eBlock['parent']->empty());

			$positions = array_flip(array_values($ids));

			if(
				$cBlock->empty() or
				count($ids) !== $cBlock->count() or
				count($positions) !== count($ids) or
				array_diff($ids, $cBlock->getIds()) !== []
			) {

				Block::fail('positionsIncomplete');
				Block::model()->commit();

				return;

			}

			foreach($cBlock as $eBlock) {

				$eBlock['position'] = $positions[$eBlock['id']];

				Block::model()
					->select('position')
					->update($eBlock);

			}

			self::touch($cBlock->first());

		Block::model()->commit();

	}

	/**
	 * Un bloc d'un arbre, à toute profondeur, par son id ; vide s'il n'y est pas.
	 */
	public static function findInTree(\Collection $cBlock, int $id): Block {

		foreach($cBlock as $eBlock) {

			if($eBlock['id'] === $id) {
				return $eBlock;
			}

			$eBlockFound = self::findInTree($eBlock['cBlock'], $id);

			if($eBlockFound->notEmpty()) {
				return $eBlockFound;
			}

		}

		return new Block();

	}

	/**
	 * Une place où un bloc peut aller et d'où il peut partir : le premier niveau, ou le corps d'un
	 * conteneur. Un enfant d'une liste fixe (une étape, un volet) reste dans son parent.
	 */
	private static function isPlace(Block $eBlockParent): bool {

		return (
			$eBlockParent->empty() or
			BlockSetting::resolve($eBlockParent['type'], 'BlockTypeLib')::getChildrenScope($eBlockParent['type']) !== NULL
		);

	}

	/**
	 * Le type d'un bloc est-il admis sous ce parent, ou au premier niveau quand il est vide ? `$types` sont
	 * ceux de l'objet (`getTypesByOwner()` de l'usage).
	 */
	private static function isAdmitted(string $type, Block $eBlockParent, array $types, string $owner): bool {

		if($eBlockParent->empty()) {
			return in_array($type, array_merge($types, self::getTypesPlaced($owner)), TRUE);
		}

		return in_array($type, self::getTypesByParent($eBlockParent['type'], $types), TRUE);

	}

	/**
	 * Une liste d'étapes, ses types dans l'ordre des rangs, commence par une étape : une sous-étape
	 * appartient à l'étape qui la précède. C'est le seul ordre qu'une fratrie doit tenir : au premier
	 * niveau comme dans une Section, contenus, conteneurs, Sections et Sous-sections se suivent dans
	 * n'importe quel ordre (décidé le 2026-11-13).
	 */
	private static function isStepsOrdered(array $types): bool {
		return ($types === [] or $types[0] !== BlockTypeLib::SUBSTEP);
	}

	/**
	 * Le type d'un parent relu sous le verrou, `NULL` au premier niveau.
	 */
	private static function getParentType(\Collection $cBlockLocked, Block $eBlockParent): ?string {

		return $eBlockParent->empty() ? NULL : $cBlockLocked[$eBlockParent['id']]['type'];

	}

	/**
	 * « Déplacer vers » : le bloc va en fin du corps de `$eBlockParent`, ou, s'il est vide, au premier
	 * niveau, juste après son ancêtre de premier niveau. Sous le verrou de l'objet, le bloc et le parent se
	 * relisent : l'un ou l'autre disparu, ou une place qui n'en est pas une (un parent à liste fixe, le
	 * bloc lui-même ou sa descendance, un type que le parent n'admet pas), et rien ne s'écrit
	 * (`Block::parent.place`).
	 */
	public static function move(Block $e, Block $eBlockParent, array $types): void {

		$e->expects(['owner', 'reference']);

		Block::model()->beginTransaction();

			$cBlockLocked = self::lockObject($e['owner'], $e['reference']);

			if(
				$cBlockLocked->offsetExists($e['id']) === FALSE or
				($eBlockParent->notEmpty() and $cBlockLocked->offsetExists($eBlockParent['id']) === FALSE)
			) {

				Block::fail('gone');
				Block::model()->commit();

				return;

			}

			$cBlock = self::buildTree(self::getFlatLocked($e['owner'], $e['reference']));

			$eBlockTree = self::findInTree($cBlock, $e['id']);
			$eBlockOld = $eBlockTree['parent']->empty() ? new Block() : self::findInTree($cBlock, $eBlockTree['parent']['id']);
			$eBlockNew = $eBlockParent->empty() ? new Block() : self::findInTree($cBlock, $eBlockParent['id']);

			$top = $e['id'];

			for($eBlockAncestor = $eBlockTree; $eBlockAncestor['parent']->notEmpty(); $eBlockAncestor = self::findInTree($cBlock, $eBlockAncestor['parent']['id'])) {
				$top = $eBlockAncestor['parent']['id'];
			}

			if(
				self::isPlace($eBlockOld) === FALSE or
				self::isPlace($eBlockNew) === FALSE or
				($eBlockNew->notEmpty() and self::findInTree(new \Collection([$eBlockTree['id'] => $eBlockTree]), $eBlockNew['id'])->notEmpty()) or
				self::isAdmitted($eBlockTree['type'], $eBlockNew, $types, $e['owner']) === FALSE
			) {

				Block::fail('parent.place');
				Block::model()->commit();

				return;

			}

			// La place quittée se resserre. Un tableau de valeurs : l'écriture vise toute la fratrie qui suit.
			self::whereSiblings($eBlockTree)
				->wherePosition('>', $eBlockTree['position'])
				->update(['position' => new \Sql('position - 1')]);

			if($eBlockNew->empty()) {

				$position = $cBlock[$top]['position'] + 1;

				if($top === $e['id']) {
					$position = $eBlockTree['position'];
				}

				// La place prise s'ouvre. Même forme pour la même raison.
				self::whereSiblings(new Block(['owner' => $e['owner'], 'reference' => $e['reference'], 'parent' => new Block()]))
					->whereId('!=', $e['id'])
					->wherePosition('>=', $position)
					->update(['position' => new \Sql('position + 1')]);

			} else {

				$position = self::whereSiblings(new Block(['owner' => $e['owner'], 'reference' => $e['reference'], 'parent' => $eBlockNew]))
					->whereId('!=', $e['id'])
					->option('for-update')
					->count();

			}

			$e['parent'] = $eBlockNew;
			$e['position'] = $position;

			Block::model()
				->select('parent', 'position')
				->update($e);

			self::touch($e);

		Block::model()->commit();

	}

	/**
	 * Les types de la fratrie où `$e` naît, relus sous le verrou (`lockObject()`), dans l'ordre qu'ils
	 * auront s'il naît à la place qu'`insert()` lui donnera : après `eBlockAfter`, à celle de
	 * `eBlockBefore`, ou en dernier.
	 */
	private static function getSiblingTypesWith(\Collection $cBlockLocked, Block $e): array {

		$siblings = [];

		foreach($cBlockLocked as $eBlock) {
			if($eBlock['parent']->is($e['parent'])) {
				$siblings[$eBlock['position']] = $eBlock['type'];
			}
		}

		ksort($siblings);
		$types = array_values($siblings);

		if($e['eBlockAfter']->notEmpty()) {
			$position = $e['eBlockAfter']['position'] + 1;
		} else if($e['eBlockBefore']->notEmpty()) {
			$position = $e['eBlockBefore']['position'];
		} else {
			$position = count($types);
		}

		array_splice($types, $position, 0, [$e['type']]);

		return $types;

	}

	/**
	 * L'ordre de l'objet depuis le plan, qui range aussi les corps des conteneurs : `$tree` est la liste
	 * de `[id, id du parent ou null]` dans l'ordre de l'écran. Elle se juge en entier, sur les lignes
	 * relues sous le verrou : exactement les blocs de premier niveau, ceux d'un conteneur et les étapes et
	 * sous-étapes d'une liste d'étapes, chacun une fois, chacun à une place qui l'admet, aucune sous-étape
	 * avant la première étape,
	 * et un enfant d'une liste fixe, une étape comprise, qui ne quitte pas son parent. Sinon rien ne
	 * s'écrit (`Block::positionsIncomplete`, `Block::parent.place`).
	 */
	public static function updateTree(string $owner, int $reference, array $tree, array $types): array {

		Block::model()->beginTransaction();

			$cBlockFlat = self::lockObject($owner, $reference)->empty() ? new \Collection() : self::getFlatLocked($owner, $reference);

			if($cBlockFlat->empty()) {

				Block::fail('positionsIncomplete');
				Block::model()->commit();

				return [];

			}

			self::buildTree($cBlockFlat);

			$expected = [];

			foreach($cBlockFlat as $id => $eBlock) {

				if(
					$eBlock['parent']->empty() or
					BlockSetting::resolve($cBlockFlat[$eBlock['parent']['id']]['type'], 'BlockTypeLib')::isContainer($cBlockFlat[$eBlock['parent']['id']]['type']) or
					$cBlockFlat[$eBlock['parent']['id']]['type'] === BlockTypeLib::STEPS
				) {
					$expected[$id] = TRUE;
				}

			}

			$parents = [];

			foreach($tree as $node) {

				if(
					is_array($node) === FALSE or
					array_is_list($node) === FALSE or
					count($node) !== 2 or
					is_int($node[0]) === FALSE or
					($node[1] !== NULL and is_int($node[1]) === FALSE) or
					array_key_exists($node[0], $parents)
				) {
					throw new \NotExpectedAction('Tree');
				}

				$parents[$node[0]] = $node[1];

			}

			if(
				array_diff_key($parents, $expected) !== [] or
				array_diff_key($expected, $parents) !== []
			) {

				Block::fail('positionsIncomplete');
				Block::model()->commit();

				return [];

			}

			$positions = [];
			$counts = [];
			$typesByParent = [];

			foreach($parents as $id => $parentId) {

				$eBlock = $cBlockFlat[$id];
				$oldParentId = $eBlock['parent']->empty() ? NULL : $eBlock['parent']['id'];
				$eBlockOld = ($oldParentId === NULL) ? new Block() : $cBlockFlat[$oldParentId];

				if($parentId !== NULL and $cBlockFlat->offsetExists($parentId) === FALSE) {
					throw new \NotExpectedAction('Tree parent');
				}

				$eBlockNew = ($parentId === NULL) ? new Block() : $cBlockFlat[$parentId];

				if(
					$oldParentId !== $parentId and (
						self::isPlace($eBlockOld) === FALSE or
						self::isPlace($eBlockNew) === FALSE or
						self::isAdmitted($eBlock['type'], $eBlockNew, $types, $owner) === FALSE or
						($eBlockNew->notEmpty() and self::findInTree(new \Collection([$id => $eBlock]), $parentId)->notEmpty())
					)
				) {

					Block::fail('parent.place');
					Block::model()->commit();

					return [];

				}

				// Le rang suit l'ordre de la liste, dans chaque fratrie ; le premier niveau a la clé 0.
				$key = ($parentId === NULL) ? 0 : $parentId;

				if(array_key_exists($key, $counts) === FALSE) {
					$counts[$key] = 0;
				}

				$positions[$id] = $counts[$key]++;
				$typesByParent[$key][] = $eBlock['type'];

			}

			// Chaque liste d'étapes commence par une étape.
			foreach($typesByParent as $key => $siblingTypes) {

				if(
					$key !== 0 and
					$cBlockFlat[$key]['type'] === BlockTypeLib::STEPS and
					self::isStepsOrdered($siblingTypes) === FALSE
				) {

					Block::fail('parent.place');
					Block::model()->commit();

					return [];

				}

			}

			// Les fratries qui ont changé, par leur parent (0 pour le premier niveau) : la réponse ne rend
			// qu'elles (`block.v.php`).
			$changed = [];

			foreach($parents as $id => $parentId) {

				$eBlock = $cBlockFlat[$id];
				$oldParentId = $eBlock['parent']->empty() ? NULL : $eBlock['parent']['id'];

				if($oldParentId !== $parentId or $eBlock['position'] !== $positions[$id]) {
					$changed[($oldParentId === NULL) ? 0 : $oldParentId] = TRUE;
					$changed[($parentId === NULL) ? 0 : $parentId] = TRUE;
				}

				$eBlock['parent'] = ($parentId === NULL) ? new Block() : new Block(['id' => $parentId]);
				$eBlock['position'] = $positions[$id];

				Block::model()
					->select('parent', 'position')
					->update($eBlock);

			}

			self::touch($cBlockFlat->first());

		Block::model()->commit();

		return array_keys($changed);

	}

	/**
	 * La copie se range juste après l'original, dans sa fratrie, avec des copies de ses enfants aux
	 * mêmes rangs. Elle ne passe pas par `create()`, qui donnerait à un parent une première étape
	 * neuve : ce sont celles de l'original qu'il reçoit. Chaque image est dupliquée à part
	 * (`duplicateMedia()`).
	 *
	 * Un enfant ne se copie pas dans un parent plein (`isFull()`) : la copie serait l'enfant de trop que
	 * `Block::type.full` refuse à la création. Une vidéo ne se copie pas non plus, l'objet n'en portant
	 * qu'une (`Block::url.video`). Rend alors un bloc vide.
	 *
	 * La copie d'un bloc qui porte la variante unique de son type naît sur la première, l'original la
	 * gardant : une copie de la meilleure réponse est une réponse ordinaire. Les enfants d'un parent
	 * copié gardent la leur, leur fratrie étant neuve.
	 */
	public static function duplicate(Block $e): Block {

		// Un type posé une fois par objet n'a pas de copie (`getTypesPlaced()`).
		if(in_array($e['type'], self::getTypesPlaced($e['owner']), TRUE)) {
			Block::fail('type.placed');
			return new Block();
		}

		if($e['type'] === BlockTypeLib::VIDEO) {
			Block::fail('url.video');
			return new Block();
		}

		$eBlockCopy = new Block($e->extracts(self::getPropertiesCopied()));

		if(self::hasVariantUnique($eBlockCopy)) {
			$eBlockCopy['variant'] = self::getDefaultVariant($eBlockCopy['type']);
		}

		// La copie vit dans le même objet que l'original, où une ancre ne vise qu'un bloc
		// (`Block::anchor.duplicate`) : un lien posé sur l'original continue de le viser.
		$eBlockCopy['anchor'] = NULL;

		$eBlockCopy['eBlockAfter'] = $e;
		$eBlockCopy['eBlockBefore'] = new Block();

		$cBlockCopy = new \Collection();

		Block::model()->beginTransaction();

			$cBlockLocked = self::lockObject($e['owner'], $e['reference']);

			if($cBlockLocked->offsetExists($e['id']) === FALSE) {

				Block::fail('gone');
				Block::model()->commit();

				return new Block();

			}

			// Le plafond d'enfants se juge sur les lignes tenues : deux copies croisées ne le dépassent pas.
			if(self::isFull(self::getParent($e))) {

				Block::fail('type.full');
				Block::model()->commit();

				return new Block();

			}

			// La copie se range après l'original à la place que lui donne la ligne tenue.
			$e['position'] = $cBlockLocked[$e['id']]['position'];

			$eBlockSource = self::getSubtree($e);

			// Une vidéo plus bas dans la descendance ne se copie pas davantage que la vidéo elle-même.
			if(self::hasType($eBlockSource['cBlock'], BlockTypeLib::VIDEO)) {

				Block::fail('url.video');
				Block::model()->commit();

				return new Block();

			}

			// Une étape se copie avec ses sous-étapes, et la copie se range après la dernière : rangée entre
			// l'étape et elles, elle les lui prendrait.
			$cBlockSubstep = ($e['type'] === BlockTypeLib::ITEM) ? self::getSubsteps($e) : new \Collection();

			if($cBlockSubstep->notEmpty()) {
				$eBlockCopy['eBlockAfter'] = $cBlockSubstep->last();
			}

			self::insert($eBlockCopy);

			$cBlockCopy[$eBlockCopy['id']] = $eBlockCopy;

			self::duplicateDescendants($eBlockSource['cBlock'], $eBlockCopy, $cBlockCopy);

			$eBlockAfter = $eBlockCopy;

			foreach($cBlockSubstep as $eBlockSubstep) {

				$eBlockSubstepCopy = new Block($eBlockSubstep->extracts(self::getPropertiesCopied()));
				$eBlockSubstepCopy['eBlockAfter'] = $eBlockAfter;
				$eBlockSubstepCopy['eBlockBefore'] = new Block();

				self::insert($eBlockSubstepCopy);

				$cBlockCopy[$eBlockSubstepCopy['id']] = $eBlockSubstepCopy;
				$eBlockAfter = $eBlockSubstepCopy;

			}

			self::touch($eBlockCopy);

			self::duplicateMedia($cBlockCopy);

		Block::model()->commit();

		return $eBlockCopy;

	}

	/**
	 * Les copies d'une descendance sous la copie de son parent, aux mêmes rangs. Chacune naît sans ancre,
	 * pour la même raison que la copie elle-même.
	 */
	private static function duplicateDescendants(\Collection $cBlock, Block $eBlockParentCopy, \Collection $cBlockCopy): void {

		foreach($cBlock as $eBlockChild) {

			$eBlockChildCopy = new Block($eBlockChild->extracts(self::getPropertiesCopied()));
			$eBlockChildCopy['parent'] = $eBlockParentCopy;
			$eBlockChildCopy['position'] = $eBlockChild['position'];
			$eBlockChildCopy['anchor'] = NULL;

			parent::create($eBlockChildCopy);

			$cBlockCopy[$eBlockChildCopy['id']] = $eBlockChildCopy;

			self::duplicateDescendants($eBlockChild['cBlock'], $eBlockChildCopy, $cBlockCopy);

		}

	}

	/**
	 * Tous les blocs d'un objet, recopiés sur un autre du même usage, aux mêmes rangs. Sans `touch()` :
	 * l'appelant copie l'objet entier et le date lui-même. Un bloc enfant suit son parent, dont l'id
	 * change à la copie : l'arbre se recopie donc de haut en bas, chaque parent avant ses enfants. Le
	 * verrou est celui de l'objet où l'on écrit ; la source se lit comme avant, sans verrou.
	 */
	public static function duplicateByOwnerAndReference(string $owner, int $referenceFrom, int $referenceTo): void {

		$cBlock = self::buildTree(self::getFlat($owner, $referenceFrom));

		$cBlockCopy = new \Collection();

		Block::model()->beginTransaction();

			self::lockObject($owner, $referenceTo);

			self::duplicateTree($cBlock, $referenceTo, new Block(), $cBlockCopy);

			self::duplicateMedia($cBlockCopy);

		Block::model()->commit();

	}

	/**
	 * Une fratrie recopiée sur l'objet `$referenceTo`, sous la copie de son parent, puis la descendance
	 * de chacun. Les ancres suivent : l'objet copié est neuf, et un lien vers une section de l'original
	 * vise la même section dans sa copie.
	 */
	private static function duplicateTree(\Collection $cBlock, int $referenceTo, Block $eBlockParentCopy, \Collection $cBlockCopy): void {

		foreach($cBlock as $eBlock) {

			$eBlockCopy = new Block($eBlock->extracts(self::getPropertiesCopied()));
			$eBlockCopy['reference'] = $referenceTo;
			$eBlockCopy['position'] = $eBlock['position'];
			$eBlockCopy['parent'] = $eBlockParentCopy;

			parent::create($eBlockCopy);

			$cBlockCopy[$eBlockCopy['id']] = $eBlockCopy;

			self::duplicateTree($eBlock['cBlock'], $referenceTo, $eBlockCopy, $cBlockCopy);

		}

	}

	/**
	 * Sans `touch()` ni resserrement des rangs : l'objet disparaît avec ses blocs, enfants compris, et
	 * leurs images, dans la transaction de l'appelant.
	 */
	public static function deleteByOwnerAndReference(string $owner, int $reference): void {

		foreach(self::getFlat($owner, $reference) as $eBlock) {
			self::deleteMediaByBlock($eBlock);
			parent::delete($eBlock);
		}

	}

	/**
	 * Pose l'image d'un bloc depuis un fichier local, que l'appelant a reçu et retire : le moteur ne sait
	 * pas comment l'image est arrivée. Le bloc et l'objet sont datés comme pour toute écriture de bloc.
	 * Le type admis se juge avant (`Block::acceptMedia()`). Les repères d'une étape (`settings.marks`)
	 * restent : une capture remplacée reprend le même écran, et celui qui veut les déplacer réécrit le
	 * réglage.
	 */
	public static function putMedia(Block $e, string $file): void {

		$e->expects(['owner', 'reference', 'media']);

		// L'image ne se pose que sur un bloc relu sous le verrou de son objet : un bloc retiré entre-temps
		// ne reçoit rien, et rien ne reste posé pour le ménage.
		Block::model()->beginTransaction();

			if(self::lockObject($e['owner'], $e['reference'])->offsetExists($e['id']) === FALSE) {

				Block::fail('gone');
				Block::model()->commit();

				return;

			}

			// Une image refusée (`media_invalid_format`) lève avant toute écriture : l'étage se referme, comme
			// sur un refus de l'index (`create()`), sans rien annuler de la transaction d'un appelant.
			try {
				\media\ApiLib::putFile('block-item', $e, $file);
			} catch(\ApiException $exception) {
				Block::model()->commit();
				throw $exception;
			}

			self::touchMedia($e);

		Block::model()->commit();

	}

	/**
	 * La largeur de l'image d'origine de chaque bloc qui en porte une (`mediaWidth`), et celle de chacun
	 * de ses formats (`mediaWidthByFormat`), à toute profondeur, que le rendu d'une capture lit pour
	 * proposer une image plus définie aux écrans à forte densité (`BlockTypeUi::getStepMedia()`). Une
	 * capture s'affiche à sa taille propre : les largeurs annoncées au navigateur doivent être les
	 * vraies, sinon il en déduit une autre taille d'affichage. Toute image écrite ou copiée porte ses
	 * métadonnées, largeur et hauteur comprises (`ServerLib::putImage()`, `ServerLib::copy()`).
	 *
	 * Un format borne le plus grand côté, et l'image n'est réduite qu'au-delà de
	 * `IMAGE_RESIZE_REQUIRED_FACTOR` fois cette borne (`ServerLib::buildFormats()`,
	 * `ImageLib::resize()`) : une capture en hauteur, ou à peine plus large que la borne, n'a donc pas
	 * la largeur du format. Le format de lecture (`m`) est toujours là ; un format plus grand ne l'est
	 * que s'il apporte des pixels, plus que le précédent et moins que l'original.
	 */
	public static function fillMediaWidth(\Collection $cBlock): void {

		$lib = new \media\BlockItemLib();

		foreach($cBlock as $eBlock) {

			if($eBlock['media'] !== NULL) {

				$metadata = $lib->getMetadata(substr($eBlock['media'], 0, 20));

				$width = $metadata['width'];
				$height = $metadata['height'];

				$widthByFormat = [];
				$widthPrevious = 0;

				foreach(\media\MediaSetting::$types['block-item']['imageFormat'] as $name => $format) {

					if(max($width, $height) / $format < \media\MediaSetting::IMAGE_RESIZE_REQUIRED_FACTOR) {
						$widthFormat = $width;
					} else if($width < $height) {
						$widthFormat = (int)($width * $format / $height);
					} else {
						$widthFormat = $format;
					}

					if(
						$name === 'm' or
						($widthFormat > $widthPrevious and $widthFormat < $width)
					) {
						$widthByFormat[$name] = $widthFormat;
						$widthPrevious = $widthFormat;
					}

				}

				$eBlock['mediaWidth'] = $width;
				$eBlock['mediaWidthByFormat'] = $widthByFormat;

			}

			self::fillMediaWidth($eBlock['cBlock']);

		}

	}

	/**
	 * Retire l'image d'un bloc. Sans image, rien ne change, et rien n'est daté. Elle part par le même
	 * chemin que celle d'un bloc retiré (`deleteMediaByBlock()`). Les repères d'une étape partent avec
	 * elle : placés en pourcentage de cette image, ils ne désignent plus rien.
	 */
	public static function deleteMedia(Block $e): void {

		$e->expects(['owner', 'reference', 'media', 'settings']);

		if($e['media'] === NULL) {
			return;
		}

		$eBlockBefore = new Block(['media' => $e['media']]);

		$settings = $e['settings'];
		unset($settings['marks']);

		$e['media'] = NULL;
		$e['settings'] = $settings;
		$e['updatedAt'] = new \Sql('NOW()');

		Block::model()->beginTransaction();

			if(self::lockObject($e['owner'], $e['reference'])->offsetExists($e['id']) === FALSE) {

				Block::fail('gone');
				Block::model()->commit();

				return;

			}

			Block::model()
				->select('media', 'settings', 'updatedAt')
				->update($e);

			self::deleteMediaByBlock($eBlockBefore);

			self::touch($e);

		Block::model()->commit();

		\media\BlockItemLib::deleteFiles();

	}

	/**
	 * `MediaLib` écrit la colonne seule : la date du bloc et celle de l'objet se posent ici, ensemble.
	 */
	private static function touchMedia(Block $e): void {

		$e['updatedAt'] = new \Sql('NOW()');

		Block::model()->beginTransaction();

			if(self::lockObject($e['owner'], $e['reference'])->offsetExists($e['id']) === FALSE) {

				Block::fail('gone');
				Block::model()->commit();

				return;

			}

			Block::model()
				->select('updatedAt')
				->update($e);

			self::touch($e);

		Block::model()->commit();

	}

	/**
	 * Le seul chemin par lequel l'image d'un bloc s'en va. Le média passe au statut retiré dans la
	 * transaction de l'appelant, et un rollback la remet en place avec sa ligne. Le fichier quitte le
	 * disque à `deleteFiles()`, que `delete()` et `deleteMedia()` appellent après leur COMMIT : il ne
	 * reste pas servi à son adresse publique. Sous `deleteByOwnerAndReference()`, la transaction est
	 * celle de l'appelant, et le fichier part au passage de `CleanLib`. Le hash se coupe à ses vingt
	 * caractères : la colonne porte derrière lui la couleur dominante et la version, que la table
	 * `media` ne connaît pas, et `MediaLib::delete()`, qui ne coupe pas, laisserait le média actif.
	 */
	private static function deleteMediaByBlock(Block $e): void {

		if($e['media'] !== NULL) {
			new \media\BlockItemLib()->deleteByHash(substr($e['media'], 0, 20));
		}

	}

	/**
	 * Chaque copie prend sa propre image, sous un hash neuf : `ApiLib::putFile()` remplace l'image
	 * d'un bloc en réutilisant son hash, et écraserait sinon celle de l'original. Les fichiers se
	 * copient après les lignes, au plus près du COMMIT : un fichier copié sur le disque survit à un
	 * rollback.
	 *
	 */
	private static function duplicateMedia(\Collection $cBlockCopy): void {

		foreach($cBlockCopy as $eBlockCopy) {

			if($eBlockCopy['media'] === NULL) {
				continue;
			}

			new \media\BlockItemLib()->duplicate($eBlockCopy);

			Block::model()
				->select('media')
				->update($eBlockCopy);

		}

	}

	/**
	 * Coupe un bloc texte au « / » (`doSplit`). `$e` porte le texte d'avant, `$eBlockRest` celui
	 * d'après, construits tous deux par `build()`. Le bloc choisi dans la liste n'est pas écrit ici :
	 * il naît à son premier enregistrement, par `doCreate`, comme celui du « + ».
	 *
	 * - Un texte d'avant garde le bloc, et le texte d'après, s'il y en a un, devient un texte sous lui.
	 * - Sans texte d'avant, rien ne reste au-dessus : le bloc garde le texte d'après, et le bloc choisi
	 *   se pose avant lui.
	 * - Sans l'un ni l'autre, le bloc ne portait que le « / » : il est retiré.
	 *
	 * Tout s'écrit dans la même transaction, et l'objet n'est daté qu'une fois. Rend `FALSE` si le bloc
	 * a été retiré.
	 */
	public static function split(Block $e, Block $eBlockRest): bool {

		$e->expects(['owner', 'reference', 'parent', 'position', 'content']);
		$eBlockRest->expects(['content']);

		Block::model()->beginTransaction();

			$cBlockLocked = self::lockObject($e['owner'], $e['reference']);

			// Un bloc retiré entre-temps n'a plus rien à couper : il quitte l'écran comme un bloc vidé.
			if($cBlockLocked->offsetExists($e['id']) === FALSE) {

				Block::fail('gone');
				Block::model()->commit();

				return FALSE;

			}

			$e['position'] = $cBlockLocked[$e['id']]['position'];

			if($e['content'] === NULL and $eBlockRest['content'] === NULL) {

				self::remove($e);
				$kept = FALSE;

			} else {

				if($e['content'] === NULL) {
					$e['content'] = $eBlockRest['content'];
					$eBlockRest['content'] = NULL;
				}

				$e['updatedAt'] = new \Sql('NOW()');

				Block::model()
					->select('content', 'updatedAt')
					->update($e);

				if($eBlockRest['content'] !== NULL) {

					$eBlockRest['owner'] = $e['owner'];
					$eBlockRest['reference'] = $e['reference'];
					$eBlockRest['parent'] = $e['parent'];
					$eBlockRest['type'] = $e['type'];
					$eBlockRest['eBlockAfter'] = $e;
					$eBlockRest['eBlockBefore'] = new Block();

					self::insert($eBlockRest);

				}

				$kept = TRUE;

			}

			self::touch($e);

		Block::model()->commit();

		return $kept;

	}

	/**
	 * Tient toutes les lignes de l'objet jusqu'à la fin de la transaction, et les rend : c'est la première
	 * instruction de toute transaction de ce fichier. Chaque écriture de blocs prend ainsi les mêmes
	 * lignes, par le même index et dans le même ordre, avant d'en écrire une seule : deux écritures sur
	 * un même objet se suivent au lieu de s'interbloquer, quel que soit l'ordre de ce qu'elles relisent
	 * ensuite. Ce qu'une transaction a lu avant de la prendre se relit sur ces lignes.
	 *
	 * Toute lecture de blocs qui suit, dans la transaction, se fait verrouillée (`->option('for-update')`) :
	 * la lecture simple de `exists()` fige l'instantané de la transaction avant l'attente du verrou, et une
	 * lecture simple rendrait encore l'état d'avant, sans ce qu'un geste validé pendant l'attente a écrit.
	 * Une lecture verrouillée rend la dernière version validée.
	 *
	 * Un refus jugé sous le verrou (`Block::fail()`) referme la transaction par `commit()`, jamais par
	 * `rollBack()`. Il tombe avant toute écriture, ou sur la première, que l'index a refusée (l'ancre,
	 * `Block::anchor.duplicate`) : il n'y a rien à valider. Et le cadriciel n'annule pas un étage seul :
	 * `rollBack()` viderait aussi la transaction de l'appelant qui écrit le bloc dans la sienne.
	 *
	 * Un objet sans bloc n'a pas de ligne à tenir, et ne prend aucun verrou : une lecture verrouillée sur
	 * des lignes absentes poserait des verrous d'intervalle sur l'index, que deux objets voisins partagent,
	 * et deux premiers blocs écrits sur deux leçons différentes s'interbloqueraient (mesuré à la relecture).
	 * Deux premiers blocs écrits au même instant sur un même objet passent alors tous deux, comme avant le
	 * verrou. `deleteByOwnerAndReference()` n'en prend pas : il tourne dans la transaction de l'objet qui
	 * disparaît, qui a pris ses propres verrous avant.
	 */
	private static function lockObject(string $owner, int $reference): \Collection {

		$exists = new BlockModel()
			->whereOwner($owner)
			->whereReference($reference)
			->exists();

		if($exists === FALSE) {
			return new \Collection();
		}

		return Block::model()
			->select(['id', 'owner', 'reference', 'parent', 'position', 'type'])
			->whereOwner($owner)
			->whereReference($reference)
			->option('for-update')
			->getCollection(index: 'id');

	}

	private static function getPropertiesCopied(): array {
		return ['owner', 'reference', 'parent', 'type', 'variant', 'title', 'content', 'media', 'url', 'settings', 'anchor'];
	}

	private static function touch(Block $e): void {
		BlockSetting::resolve($e['owner'], 'BlockOwnerLib')::touch($e['owner'], $e['reference']);
	}

}
?>
