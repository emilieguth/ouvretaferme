<?php
namespace learning;

/**
 * Les blocs des leçons des formations du groupe de la clé, un par un : un enfant (une étape, une
 * réponse, un volet…) désigne son parent par `parent`, et les blocs d'une leçon se listent à plat
 * dans `Lesson_0_1betaApi` (`lesson/{id}/blocksList`). C'est le moteur des blocs qui juge et qui écrit,
 * comme à l'écran : la route pose ce que pose la page de l'éditeur (`base/block/page/block.p.php`),
 * la leçon dans `eOwner` et le parent entier, et construit ce que le type déclare.
 *
 * Un bloc neuf se range en dernier dans sa fratrie. L'ordre des blocs de premier niveau se change par
 * `lesson/{id}/blocksOrder` (`Lesson_0_1betaApi`), celui des enfants ne se change qu'à l'écran : un
 * client crée donc les enfants d'un parent dans leur ordre de lecture, et une sous-étape juste après
 * l'étape qu'elle complète. Un parent naît avec son premier enfant, que le corps décrit par `title` et
 * `content` (`BlockLib::create()`), et le retrait de son dernier enfant l'emporte. `type`, `lesson` et
 * `parent` ne changent jamais.
 *
 * Au premier niveau comme dans une Section, les blocs se suivent dans n'importe quel ordre, contenus
 * et conteneurs mêlés (`BlockLib::isStepsOrdered()`). Ce qu'un parent admet reste borné
 * (`BlockLib::getTypesByParent()`) : une Section n'admet pas de Section, une Sous-section ne se pose
 * que dans une Section et n'admet que des contenus, un Accordéon et un Encadré, un Encadré et un volet
 * n'admettent aucun conteneur, une étape ne se pose pas sous un Accordéon ni sous des Onglets, et une
 * liste d'étapes commence par une étape. La barre horizontale, `block-divider`, ne se pose qu'au
 * premier niveau, sans parent, et son corps ne porte que `lesson` et `type`. Le sommaire,
 * `learning-summary`, ne se pose aussi qu'au premier niveau, une fois par leçon (`Block::type.placed`,
 * `BlockOwnerLib::getTypesPlaced()`), et ne se copie pas ; son `settings` porte `lead`, son chapô,
 * texte simple de `BlockTypeLib::SUMMARY_LEAD_LIMIT` caractères au plus, `null` ou absent, et
 * `sections`, un booléen, `false` pour cacher la liste des sections, absent à la création pour la
 * montrer et à la modification pour garder la valeur en base ; ses enfants
 * sont des contenus, et lui seul porte une `learning-video-soon`, dont `title`, exigé, est le numéro, et `settings` porte `minutes`,
 * la durée prévue, entier de 1 à 180, `null` ou absent.
 *
 * Les deux colonnes d'une liste d'étapes, les étapes d'un côté et la capture de l'étape choisie de
 * l'autre, ne s'écrivent pas : la lecture les ouvre sur un `block-steps` de variante `numbers` dont un
 * enfant porte une capture (`LessonLib::fillReader()`). Les variantes `inline` et `check` restent sur
 * une colonne.
 *
 * `settings` est exigé à la création d'un `block-item` ou d'un `block-substep` et à sa modification
 * complète : `{}`, ou pour une étape ou une sous-étape une ou deux clés (`\block\BlockTypeLib::castItem()`) :
 * - `at`, l'instant de la vidéo de la leçon où son geste se montre, en secondes ou écrit `m:ss`, rendu
 *   toujours en secondes ;
 * - `marks`, les repères de sa capture, en pourcentage de l'image : `{"type": "box", "x", "y", "w",
 *   "h"}` pour un cadre (coin haut gauche, largeur, hauteur), `{"type": "ring", "x", "y"}` pour un
 *   anneau (son centre), au plus `\block\BlockSetting::STEP_MARKS_MAX`. Un cadre prend la forme de ce
 *   qu'il désigne par son type : `box` aux coins arrondis (une zone), `rect` aux petits coins (un champ,
 *   une ligne), `pill` (un bouton), `oval` (une icône). La liste des types peut s'allonger : un client
 *   qui lit les repères accepte un type qu'il ne connaît pas.
 * Le réglage posté remplace le réglage entier : qui ne change que les repères renvoie l'instant. L'un
 * comme l'autre sous un autre parent qu'une étape est refusé, et une leçon ne porte qu'une vidéo
 * (`Block::url.video`).
 *
 * Le réglage d'une `block-section` porte `kicker`, son surtitre ou `null`, et `kickerStyle`, sa forme,
 * `text` ou `chip` (une pastille), toujours rendu. `kickerStyle` est venu après les premiers clients :
 * absent du réglage posté, il garde la forme de la section en base, et vaut `text` à la création.
 *
 * `media` se lit, et ne s'écrit que par `block/{id}/media`, sur un `block-item` ou un `block-substep` seuls
 * (`Block::acceptMedia()`) : aucune liste de construction ne le porte, et un `media` posté avec le
 * reste du corps est ignoré. Une capture remplacée garde les repères, une capture retirée les emporte.
 * Le fichier fait au plus `\media\MediaSetting::MAX_API_IMAGE_SIZE` Mo (413 au-delà). L'original se
 * garde jusqu'à 2400 px sur son plus grand côté, réduit au-delà, et les formats de 750 et 1500 px se
 * génèrent comme à l'écran (`block-item`, `Media.s.php`). Un GIF ou un WebP animé garde son animation
 * jusqu'à 300 images et 15 millions de pixels (images × aire du canevas), et se refuse au-delà en
 * `media_invalid_format`, comme un GIF d'une seule image de plus de 15 millions de pixels. Un WebP d'une
 * seule image ne se juge pas à ce plafond, pas plus qu'un JPEG ou un PNG : seules la taille du fichier et
 * la politique d'ImageMagick du serveur le bornent, et il se refuse de même au-delà.
 *
 * Le texte d'un bloc (`content`) porte ses photos dans des figures, que `block/image` héberge : la
 * route reçoit la leçon et l'image en base64 dans `content`, au plus
 * `\block\BlockSetting::FIGURE_API_SIZE_MAX` Mo en JPEG, PNG, GIF ou WebP, et rend la figure à coller
 * dans le texte. Une figure que le nettoyage retirerait (type qui n'accepte pas de photo, attribut
 * manquant, adresse qui n'est pas web) est refusée en `Block::content.figure`, jamais perdue.
 *
 * `anchor` est la cible d'un lien vers un bloc : la leçon la rend en `id="section-<anchor>"`, et un lien
 * la vise par `<adresse de la leçon>#section-<anchor>`. Le lien ouvre le volet qui la contient, ou le
 * volet qu'elle désigne, et choisit l'étape qu'elle désigne dans le lecteur. Elle ne se pose que sur un
 * `block-section`, un `block-subsection`, un `block-text`, un `block-callout`, un `block-item` d'un
 * `block-steps` ou un `block-panel` d'un `block-accordion`, en minuscules, chiffres et tirets
 * (`reglage-des-semis`), au plus 60 caractères, et un seul bloc de la leçon la porte. Facultative à la
 * création comme à la modification, où un bloc modifié sans elle la garde, et `null` ou `""` la retire.
 * Rien ne la recalcule : renommer ou déplacer le bloc la garde, la copie d'une formation aussi, et un
 * bloc dupliqué à l'écran naît sans ancre. Elle vaut `null` sur les autres blocs.
 */
class Block_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'learning';
	public string $scopeUsage = 'course';

	public function __construct() {

		$this->create('block');
		$this->read('block/{id}');
		$this->update('block/{id}');
		$this->delete('block/{id}');

		// Poser et remplacer sont le même geste, d'où PUT, comme pour la vignette d'un produit
		// (`Product_0_1betaApi`), et l'image a sa propre route pour la même raison : elle ne se mêle pas
		// aux quelques kilooctets des autres champs.
		$this->requestPut('block/{id}/media', [], function(\ApiData $data) {

			self::validateMedia($data->e);

			$file = $this->getMediaFile($data);

			// Un bloc retiré entre-temps se dit à l'appelant (`Block::gone`).
			$fw = new \FailWatch();

			try {
				\block\BlockLib::putMedia($data->e, $file);
			} finally {
				unlink($file);
			}

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			$data->pushObject(NULL, $this->getById($data));

		});

		$this->requestDelete('block/{id}/media', [], function(\ApiData $data) {

			self::validateMedia($data->e);

			$fw = new \FailWatch();

			\block\BlockLib::deleteMedia($data->e);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			$data->pushObject(NULL, $this->getById($data));

		});

		// L'image d'un texte n'appartient à aucun bloc : le texte la cite par son hash, comme l'éditeur
		// (`/media/:put`, type `editor`), et elle reste tant qu'un contenu la cite. La leçon du corps se
		// relit dans le bornage de la clé (`load()`), et son état décide comme pour un bloc. La route rend
		// la figure prête à coller, et ses attributs pour qui écrit la sienne.
		// `/media/:put` ne demande que la connexion : la route prend la garde de l'éditeur de leçon qui héberge l'image, `Block::canWrite()`, qui renvoie à `Lesson::canUpdate()`.
		$this->requestPost('block/image', [], function(\ApiData $data) {

			self::validateImage($data->e);

			$file = $this->getMediaFile($data, \block\BlockSetting::FIGURE_API_SIZE_MAX);

			try {
				$media = \media\ApiLib::putEditor($file, \block\BlockSetting::FIGURE_API_TYPES);
			} finally {
				unlink($file);
			}

			$data->httpCode = 201;

			$data
				->push('hash', $media['hash'])
				->push('width', $media['width'])
				->push('height', $media['height'])
				->push('color', $media['color'])
				->push('version', $media['version'])
				->push('url', new \block\BlockUi()->getFigureUrl($media))
				->push('figure', new \block\BlockUi()->getFigure($media));

		});

		// `lesson` est la leçon qui porte le bloc (`reference`), `media` l'adresse de son image.
		$this->element(
			'block\Block',
			fn() => [
				'id', 'lesson', 'parent',
				'type', 'variant', 'title', 'content', 'url', 'settings', 'media', 'anchor',
				'position'
			],
			[
				'lesson' => fn(\ApiData $data, \block\Block $e) => $e['reference'],
				'media' => fn(\ApiData $data, \block\Block $e) => new \media\BlockItemUi()->getUrlByElement($e, 'm'),
			]
		);

	}

	/**
	 * Un bloc n'atteint qu'une leçon d'une formation du groupe : l'usage et l'objet bornent ensemble,
	 * `reference` n'ayant de sens que sous son usage.
	 */
	public function getNewModel(\ApiData $data): \block\BlockModel {

		Course_0_1betaApi::validateStructure($data);

		return new \block\BlockModel()
			->whereOwner(BlockOwnerLib::LESSON)
			->whereReference('IN', $this->getLessonModel($data)->select('id')->getSql());

	}

	/**
	 * La leçon et le parent se posent dans `load()`, une fois le corps lu.
	 */
	public function getNewElement(\ApiData $data): \block\Block {

		Course_0_1betaApi::validateStructure($data);

		return new \block\Block([
			'owner' => BlockOwnerLib::LESSON,
			'type' => NULL,
		]);

	}

	/**
	 * Comme `applyElement()` de la page de l'éditeur : les droits et l'état sont ceux de la leçon
	 * (`Block::acceptWrite()`), et le parent entier porte le type que lisent `title.missing` et le
	 * plafond de ses enfants.
	 */
	public function getById(\ApiData $data): \block\Block {

		$eBlock = parent::getById($data);
		$eBlock['eOwner'] = BlockOwnerLib::getOwner($eBlock['owner'], $eBlock['reference']);
		$eBlock['parent'] = \block\BlockLib::getParent($eBlock);

		return $eBlock;

	}

	/**
	 * Un bloc neuf a besoin de sa leçon et de son parent avant que ses propriétés soient construites :
	 * `acceptCreate()` juge l'état de la leçon, et la place décide des propriétés construites
	 * (`getPropertiesCreate()`). `getNewElement()` ne peut pas s'en charger, `ModuleApi::load()`
	 * l'appelant avant d'avoir lu le corps.
	 *
	 * Les deux se relisent dans le bornage de la clé : une leçon d'un autre groupe est introuvable, comme
	 * un parent d'une autre leçon.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		parent::load($data, $routeInfo);

		if($routeInfo['id']) {
			return;
		}

		$fw = new \FailWatch();

		$this->getArgument($data, $data->body, 'lesson', new \FilterValidator('serial'));

		// Sans parent, ou un parent à `null`, le bloc est de premier niveau.
		if(($data->body['parent'] ?? NULL) !== NULL) {
			$this->getArgument($data, $data->body, 'parent', new \FilterValidator('serial'));
		}

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

		$eLesson = $this->getLessonModel($data)
			->select(Lesson::getSelection())
			->whereId($data->get('lesson'))
			->get();

		if($eLesson->empty()) {
			throw new \ApiException('Unknown lesson', 'unknown_lesson', 404);
		}

		if($data->exists('parent')) {

			$eBlockParent = $this->getNewModel($data)
				->select(\block\Block::getSelection())
				->whereReference($eLesson['id'])
				->whereId($data->get('parent'))
				->get();

			if($eBlockParent->empty()) {
				throw new \ApiException('Unknown parent', 'unknown_parent', 404);
			}

		} else {
			$eBlockParent = new \block\Block();
		}

		$data->e->merge([
			'reference' => $eLesson['id'],
			'eOwner' => $eLesson,
			'parent' => $eBlockParent,
		]);

	}

	/**
	 * Le type posté, puis ce qu'il écrit s'il est admis à cette place, comme à l'écran. Un parent reçoit
	 * aussi le titre et le texte de son premier enfant (`BlockTypeLib::getPropertiesCreate()`).
	 */
	public function getPropertiesCreate(\ApiData $data): \Closure {
		return fn(\block\Block $e) => array_merge(
			\block\BlockLib::getPropertiesCreateByType($e, $data->body['type'] ?? NULL),
			self::getPropertiesAnchor($data)
		);
	}

	/**
	 * Ce que le type du bloc écrit, comme à l'écran : un type se choisit à la création et ne change plus.
	 */
	public function getPropertiesUpdate(\ApiData $data): \Closure {
		return fn(\block\Block $e) => array_merge(
			\block\BlockSetting::resolve($e['type'], 'BlockTypeLib')::getProperties($e['type']),
			self::getPropertiesAnchor($data),
			self::getPropertiesContainer($data, $e)
		);
	}

	/**
	 * Le fond d'une Section (`variant`) s'ajoute au contrat après ses premiers clients : un corps
	 * complet, création ou PUT sans `properties`, qui ne le porte pas reprend la carte pour une Section
	 * neuve, la valeur en base sinon. Un PUT qui nomme `variant` dans `properties` doit le porter, comme
	 * toute propriété qu'il cite. Les autres types à variantes l'exigent depuis leur arrivée.
	 *
	 * La forme du surtitre d'une Section (`settings.kickerStyle`) est venue de même après eux : un
	 * réglage posté sans elle garde celle de la section en base, et vaut le texte à la création
	 * (`BlockTypeLib::castSection()`).
	 *
	 * Le chapô du sommaire (`settings.lead`) est venu après ses premiers clients : un corps complet qui ne
	 * porte pas `settings` vaut un sommaire sans chapô à la création, et garde celui de la base sinon.
	 * Le choix de cacher sa liste (`settings.sections`) aussi : un réglage posté sans lui la montre à la
	 * création (`BlockTypeLib::castSummary()`), et garde celui de la base à la modification.
	 */
	public function convertProperties(\ApiData $data, array $properties, \PropertyList $l): array {

		$create = ($l->for === 'create');
		$type = $create ? ($data->body['type'] ?? NULL) : $data->e['type'];

		if(
			$type === \block\BlockTypeLib::SECTION and
			array_key_exists('variant', $data->body) === FALSE and
			($create or $data->body['properties'] === NULL)
		) {
			$data->body['variant'] = $create ? \block\BlockTypeLib::CARD : $data->e['variant'];
		}

		if(
			$type === \block\BlockTypeLib::SECTION and
			$create === FALSE and
			array_key_exists('settings', $data->body) and
			is_array($data->body['settings']) and
			array_key_exists('kickerStyle', $data->body['settings']) === FALSE
		) {
			$data->body['settings']['kickerStyle'] = $data->e->getKickerStyle();
		}

		if(
			$type === \learning\BlockTypeLib::SUMMARY and
			array_key_exists('settings', $data->body) === FALSE and
			($create or $data->body['properties'] === NULL)
		) {
			$data->body['settings'] = $create ? [] : $data->e['settings'];
		}

		if(
			$type === \learning\BlockTypeLib::SUMMARY and
			$create === FALSE and
			array_key_exists('settings', $data->body) and
			is_array($data->body['settings']) and
			array_key_exists('sections', $data->body['settings']) === FALSE
		) {
			$data->body['settings']['sections'] = $data->e['settings']['sections'];
		}

		return parent::convertProperties($data, $properties, $l);

	}

	/**
	 * Un conteneur porte son texte dans ses blocs, et ne l'écrit pas : un `content` posté sur lui se
	 * construit pour être refusé (`Block::content.container`), plutôt qu'ignoré sans rien dire à un client
	 * qui écrivait le texte d'un Encadré avant que l'Encadré ne porte des blocs.
	 */
	private static function getPropertiesContainer(\ApiData $data, \block\Block $e): array {

		return (
			array_key_exists('content', $data->body) and
			in_array('content', \block\BlockSetting::resolve($e['type'], 'BlockTypeLib')::getProperties($e['type']), TRUE) === FALSE and
			\block\BlockSetting::resolve($e['type'], 'BlockTypeLib')::isContainer($e['type'])
		) ? ['content'] : [];

	}

	/**
	 * L'ancre ne s'écrit que par l'API, et seulement quand le corps la porte : une propriété de la liste
	 * devient exigible à chaque PUT (`ModuleApi::convertProperties()`), et un client qui ne connaît pas
	 * les ancres doit pouvoir modifier un bloc sans retirer la sienne. L'éditeur web ne l'écrit jamais,
	 * `BlockTypeLib::getProperties()` ne la portant pas. Portée par un autre bloc que ceux de la doc de la
	 * classe, elle est refusée (`Block::anchor.type`), et `null` ou `""` la retire.
	 */
	private static function getPropertiesAnchor(\ApiData $data): array {
		return array_key_exists('anchor', $data->body) ? ['anchor'] : [];
	}

	/**
	 * Les leçons des formations du groupe. La requête est citée sous celle des blocs : la formation
	 * prend le troisième préfixe d'alias.
	 */
	private function getLessonModel(\ApiData $data): LessonModel {

		return new LessonModel()
			->whereCourse('IN', new CourseModel()->select('id')->whereCommunity($data->eStructure)->getSql('t'));

	}

	/**
	 * Le transport de l'image, seul endroit de la ressource qui le lit : le fichier rendu est confié à
	 * `BlockLib::putMedia()`, qui ne sait pas d'où il vient. Le corps porte l'image en base64 dans
	 * `content`, comme la vignette d'un produit.
	 */
	private function getMediaFile(\ApiData $data, int $sizeMax = \media\MediaSetting::MAX_API_IMAGE_SIZE): string {

		$content = $data->body['content'] ?? NULL;

		if(is_string($content) === FALSE or $content === '') {
			throw new \ApiException('Missing content', 'missing_content', 400);
		}

		return \media\ApiLib::decode($content, $sizeMax);

	}

	/**
	 * L'image d'un texte suit l'état de la leçon, comme un bloc qui s'y écrit : l'élément est le bloc
	 * neuf que `load()` a rattaché à la leçon du corps.
	 */
	private static function validateImage(\block\Block $eBlock): void {

		if($eBlock->acceptWrite() === FALSE) {
			throw new \ApiException('Can not update', 'accept_update', 412, []);
		}

	}

	private static function validateMedia(\block\Block $eBlock): void {

		if($eBlock->acceptUpdate() === FALSE) {
			throw new \ApiException('Can not update', 'accept_update', 412, []);
		}

		if($eBlock->acceptMedia() === FALSE) {
			$fw = new \FailWatch();
			\block\Block::fail('media.notItem');
			throw new \ResourceApiException($fw);
		}

	}

}
?>
