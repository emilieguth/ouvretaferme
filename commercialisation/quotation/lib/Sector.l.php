<?php
namespace quotation;

/**
 * Les filières de cotations : celles de Ouvretaferme, et celles qu'un groupe ajoute.
 *
 * Six lignes partagées portent `community` à NULL — le motif du dépôt pour un
 * référentiel commun (`product\Unit`, `plant\Variety`, `Quotation` elle-même) — et
 * chaque groupe pose les siennes. Ce qu'un groupe masque des six vit à côté, dans
 * `CommunitySectorExclusion` : porté ici, il faudrait une ligne par groupe et par
 * filière avant même qu'un groupe ne touche à quoi que ce soit.
 */
class SectorLib extends SectorCrud {

	/**
	 * Le groupe pose `community`, le semis pose tout le reste : de l'entrée ne vient
	 * jamais que le nom.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['name'];
	}

	/**
	 * Les filières que voit un groupe : les six de Ouvretaferme, puis les siennes.
	 *
	 * `withDisabled` ne sert qu'à l'onglet Filières, qui doit montrer barré ce que tous
	 * les autres écrans doivent ignorer. Chaque élément porte `disabled` dans les deux
	 * cas.
	 */
	public static function getByCommunity(\structure\Structure $eStructureCommunity = new \structure\Structure(), bool $withDisabled = FALSE): \Collection {

		$cSector = self::getByCommunityIds($eStructureCommunity->exists() ? [$eStructureCommunity['id']] : []);

		$excluded = $eStructureCommunity->exists() ? self::getExclusions($eStructureCommunity) : [];

		foreach($cSector as $eSector) {
			$eSector['disabled'] = isset($excluded[$eSector['id']]);
		}

		if($withDisabled) {
			return $cSector;
		} else {
			return self::getEnabled($cSector);
		}

	}

	/**
	 * Les actives d'une lecture faite avec `withDisabled`, pour l'écran qui a besoin des deux
	 * listes sans relire la base. C'est le seul filtre des filières désactivées : un écran qui
	 * l'écrirait pour son compte pourrait diverger de ce que `Quotation::build()` accepte.
	 *
	 * `find()` et non un retrait dans la boucle : `Collection` étend `ArrayIterator`, et
	 * retirer la clé courante en pleine itération fait sauter l'élément suivant.
	 */
	public static function getEnabled(\Collection $cSector): \Collection {
		return $cSector->find(fn(Sector $eSector) => $eSector['disabled'] === FALSE);
	}

	/**
	 * Les filières qu'on peut demander à une ferme : celles de Ouvretaferme, et celles
	 * des groupes qu'elle alimente.
	 *
	 * ⚠️ **Aucune exclusion ne retire une filière ici** : un groupe qui désactive
	 * « Plants » l'ôte de ses écrans à lui, pas des prix que la ferme donne à la
	 * mercuriale générale. C'est la règle déjà écrite pour les cotations masquées
	 * (`CommunityLib::updateExclusion()`).
	 */
	public static function getByStructure(\structure\Structure $eStructure): \Collection {

		$cSector = self::getByCommunityIds(self::getCommunityIds($eStructure));

		foreach($cSector as $eSector) {
			$eSector['disabled'] = FALSE;
		}

		return $cSector;

	}

	/**
	 * La lecture des filières, et la seule : les partagées, plus celles des groupes cités.
	 *
	 * ⚠️ **Le `or()` est ici et nulle part ailleurs.** Une lecture bornée aux seuls
	 * groupes ne rendrait aucune filière de Ouvretaferme, et l'écran proposerait d'en
	 * créer une par nom déjà pris : c'est le mécanisme qui a produit 368 variétés en
	 * double sur 24 structures. Les deux accesseurs publics passent par ici, un troisième
	 * chemin de lecture rouvrirait la faute.
	 */
	private static function getByCommunityIds(array $communityIds): \Collection {

		$select = Sector::getSelection();
		// Le nom du groupe marque ses filières partout où une ferme les voit mêlées à
		// celles de Ouvretaferme.
		$select['community'] = ['name'];

		$mSector = Sector::model()
			->select($select)
			// Les partagées d'abord, dans l'ordre du produit, puis celles d'un groupe dans
			// l'ordre où il les a créées, les groupes départagés par l'identifiant.
			->sort(new \Sql('community IS NULL DESC, position ASC, id ASC'));

		if($communityIds === []) {
			$mSector->whereCommunity(NULL);
		} else {
			$mSector->or(
				fn() => $this->whereCommunity(NULL),
				fn() => $this->whereCommunity('IN', $communityIds)
			);
		}

		// Indexée par filière : tout le lot y accède par l'identifiant que porte une
		// cotation, un suivi ou un filtre d'URL.
		return $mSector->getCollection(index: 'id');

	}

	/**
	 * Les groupes qu'une ferme alimente.
	 *
	 * Les identifiants seuls : `AffiliationLib::getCommunities()` répond à la même
	 * question mais hydrate une structure entière par ligne, pour un filtre par id.
	 */
	public static function getCommunityIds(\structure\Structure $eStructure): array {

		$cAffiliation = \structure\Affiliation::model()
			->select(['structureCommunity'])
			->whereStructureProducer($eStructure)
			->whereContributesQuotation(TRUE)
			->getCollection();

		return $cAffiliation->getColumnCollection('structureCommunity')->getIds();

	}

	/**
	 * Ce qu'un groupe a désactivé, indexé par filière.
	 */
	public static function getExclusions(\structure\Structure $eStructureCommunity): array {

		$cCommunitySectorExclusion = CommunitySectorExclusion::model()
			->select(['sector'])
			->whereCommunity($eStructureCommunity)
			->getCollection();

		return array_flip($cCommunitySectorExclusion->getColumnCollection('sector')->getIds());

	}

	/**
	 * Combien de cotations chaque filière porte, pour le groupe qui les regarde.
	 *
	 * Les cotations générales actives qu'il n'a pas masquées, plus les siennes, masquées ou non :
	 * la saisie d'une ferme ne lit pas les exclusions, une cotation du réseau reste proposée à
	 * ses fermes, une cotation générale masquée ne l'est plus au titre du réseau.
	 */
	public static function countQuotations(\structure\Structure $eStructureCommunity, \Collection $cSector): array {

		if($cSector->empty()) {
			return [];
		}

		$mQuotation = Quotation::model()
			->select([
				'sector',
				'quotations' => new \Sql('COUNT(*)', 'int'),
			])
			->whereSector('IN', $cSector->getIds())
			->whereStatus(Quotation::ACTIVE)
			->or(
				fn() => $this->whereCommunity(NULL),
				fn() => $this->whereCommunity($eStructureCommunity)
			);

		$exclusions = CommunityLib::getExclusions($eStructureCommunity);

		if($exclusions !== []) {
			$mQuotation->or(
				fn() => $this->whereCommunity($eStructureCommunity),
				fn() => $this->whereId('NOT IN', array_keys($exclusions))
			);
		}

		// Zéro posé d'avance pour chaque filière : une filière sans cotation n'a pas de
		// ligne dans le groupement, et l'écran lirait une clé absente.
		$counts = array_fill_keys($cSector->getIds(), 0);

		foreach($mQuotation->group(['sector'])->getCollection() as $eQuotation) {
			$counts[$eQuotation['sector']['id']] = $eQuotation['quotations'];
		}

		return $counts;

	}

	/**
	 * Combien de cotations actives chaque filière porte dans l'onglet Cotations du groupe : celles
	 * dont l'interrupteur est allumé, générales ou à lui, toutes deux masquables.
	 *
	 * ⚠️ Ce n'est pas `countQuotations()`, qui garde une cotation du groupe masquée parce que la
	 * saisie d'une ferme ne lit pas les exclusions : le compte posé à côté d'un interrupteur doit
	 * bouger avec lui.
	 */
	public static function countActiveQuotations(\structure\Structure $eStructureCommunity, \Collection $cSector): array {

		if($cSector->empty()) {
			return [];
		}

		$mCommunityQuotation = new CommunityQuotationModel()
			->select('quotation')
			->whereCommunity($eStructureCommunity)
			->whereExcluded(TRUE);

		$mQuotation = Quotation::model()
			->select([
				'sector',
				'quotations' => new \Sql('COUNT(*)', 'int'),
			])
			->whereSector('IN', $cSector->getIds())
			->whereStatus(Quotation::ACTIVE)
			->or(
				fn() => $this->whereCommunity(NULL),
				fn() => $this->whereCommunity($eStructureCommunity)
			)
			->whereId('NOT IN', $mCommunityQuotation->getSql());

		// Zéro posé d'avance pour chaque filière : une filière sans cotation n'a pas de
		// ligne dans le groupement, et l'écran lirait une clé absente.
		$counts = array_fill_keys($cSector->getIds(), 0);

		foreach($mQuotation->group(['sector'])->getCollection() as $eQuotation) {
			$counts[$eQuotation['sector']['id']] = $eQuotation['quotations'];
		}

		return $counts;

	}

	/**
	 * Ajoute une filière au groupe.
	 *
	 * `sector` reste NULL : la valeur d'enum est la marque des six filières de
	 * Ouvretaferme, et la clé unique qui la porte interdit précisément qu'un groupe
	 * s'en approprie une.
	 */
	public static function createByCommunity(\structure\Structure $eStructureCommunity, array $input): void {

		$fw = new \FailWatch();

		$eSector = new Sector([
			'community' => $eStructureCommunity,
			'sector' => NULL,
			'production' => NULL,
			'position' => self::getNextPosition($eStructureCommunity),
		]);

		$eSector->build(['name'], $input);

		$fw->validate();

		try {
			self::create($eSector);
		}
		catch(\DuplicateException) {
			Sector::fail('name.duplicate');
		}

		$fw->validate();

	}

	/**
	 * Le rang de la filière suivante : après la dernière du groupe.
	 *
	 * La dernière ligne et non `MAX(position)` : l'agrégat est casté en entier, et un
	 * groupe sans filière rendrait 0 comme un groupe dont la première est au rang 0.
	 */
	private static function getNextPosition(\structure\Structure $eStructureCommunity): int {

		$eSector = Sector::model()
			->select(['position'])
			->whereCommunity($eStructureCommunity)
			->sort(['position' => SORT_DESC])
			->get();

		return $eSector->empty() ? 0 : $eSector['position'] + 1;

	}

	/**
	 * Une filière est-elle apparue depuis que cette ferme a répondu sur les siennes ?
	 *
	 * Ce que la ferme suit est une réponse datée (`Configuration::quotationSectorsAt`,
	 * écrite aux trois seuls endroits où elle répond) : une filière créée après cette
	 * date ne lui a jamais été proposée, et elle est décochée sans qu'on fasse rien.
	 *
	 * ⚠️ **Une ferme qui n'a jamais répondu n'est jamais visée** : sa date est NULL,
	 * `createdAt > NULL` ne rend rien, et elle rencontre de toute façon la question qui
	 * existe depuis toujours. Rien à border.
	 *
	 * Rend la filière la plus récemment apparue, ou un élément vide : c'est elle que le
	 * titre nomme, et un compte ne dirait pas laquelle.
	 */
	public static function getAddedSince(\Collection $cSector, Configuration $eConfiguration): Sector {

		if($eConfiguration['quotationSectorsAt'] === NULL) {
			return new Sector();
		}

		// ⚠️ **Les filières de groupe seulement.** Le `createdAt` d'une filière partagée ne
		// date pas une décision mais la migration qui l'a créée : les six portent la même
		// date, postérieure à toutes les réponses, et sans cette borne la question se
		// rouvrirait pour le parc entier le jour du déploiement.
		return $cSector
			->find(fn(Sector $eSector) => (
				$eSector['community']->notEmpty() and
				$eSector['createdAt'] > $eConfiguration['quotationSectorsAt']
			))
			->sort(['createdAt' => SORT_DESC])
			->first() ?? new Sector();

	}

	/**
	 * Retire une filière du groupe.
	 *
	 * Une suppression réelle et non un statut : ses cotations doivent d'abord être
	 * déplacées, donc rien ne la référence plus quand elle part.
	 *
	 * ⚠️ Rien, sauf les suivis des fermes. L'ORM ne pose aucune clé étrangère, donc aucune
	 * cascade : sans cette boucle, chaque ferme qui suivait la filière garderait une ligne
	 * pointant un identifiant disparu jusqu'à son prochain enregistrement. Lus puis
	 * supprimés un à un, comme le veut la suppression selon un critère.
	 */
	public static function deleteByCommunity(\structure\Structure $eStructureCommunity, Sector $eSector): void {

		if($eSector['community']->empty() or $eSector['community']->is($eStructureCommunity) === FALSE) {
			throw new \NotExpectedAction('Filière étrangère au groupe');
		}

		$fw = new \FailWatch();

		$quotations = Quotation::model()
			->whereSector($eSector)
			->whereStatus(Quotation::ACTIVE)
			->count();

		if($quotations > 0) {
			Sector::fail('deleteQuotations', ['quotations' => $quotations]);
		}

		$fw->validate();

		$cFollow = Follow::model()
			->select(['id'])
			->whereSector($eSector)
			->getCollection();

		foreach($cFollow as $eFollow) {
			FollowLib::delete($eFollow);
		}

		self::delete($eSector);

	}

	/**
	 * Désactive une filière de Ouvretaferme pour ce groupe seulement.
	 */
	public static function disable(\structure\Structure $eStructureCommunity, Sector $eSector): void {

		if($eSector['community']->notEmpty()) {
			throw new \NotExpectedAction('Une filière du groupe se supprime, elle ne se désactive pas');
		}

		$eCommunitySectorExclusion = new CommunitySectorExclusion([
			'community' => $eStructureCommunity,
			'sector' => $eSector,
		]);

		// Deux administrateurs qui désactivent la même filière voient la même liste :
		// le doublon dit que l'autre a déjà posé la ligne, et une exclusion ne porte
		// rien d'autre que son existence.
		try {
			CommunitySectorExclusionLib::create($eCommunitySectorExclusion);
		}
		catch(\DuplicateException) {
		}

	}

	public static function enable(\structure\Structure $eStructureCommunity, Sector $eSector): void {

		$eCommunitySectorExclusion = CommunitySectorExclusion::model()
			->select(['id'])
			->whereCommunity($eStructureCommunity)
			->whereSector($eSector)
			->get();

		if($eCommunitySectorExclusion->notEmpty()) {
			CommunitySectorExclusionLib::delete($eCommunitySectorExclusion);
		}

	}

}
?>
