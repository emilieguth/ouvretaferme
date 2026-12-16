<?php
namespace quotation;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';
require_once __DIR__.'/../../../base/structure/test/AttackBenchSecondFixture.php';

/**
 * Le banc d'attaque de `quotation` (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge). Ce paquet
 * tient les relevés de prix d'un réseau et les cotations que ses producteurs y déposent.
 *
 * A est F1, et tout ce que le banc fabrique lui appartient : la ferme que suivent les pages de `suggestion.p.php`, sa
 * configuration, et une cotation dont F1 serait le groupe. Les pages de `community.p.php` et la cotation d'un groupe
 * refusent une structure qui n'est pas un réseau (`acceptGroupQuotationSetting()`, `acceptGroupQuotation()`) : le
 * témoin, l'administrateur de F1, y est refusé, et ces routes se déclarent non jugées par le rejeu de F1 et F2. Elles
 * passent au second élément entre deux réseaux du décor, G3 et G7 (`getSecondElements()`). Ailleurs, G3 n'entre que
 * comme le réseau dont F1 alimente les relevés : par une cotation qu'il ne propose qu'à ses fermes, et par le geste qui
 * met fin à cette contribution.
 *
 * Lancement : dev/test package=quotation file=AttackBench
 */
class AttackBenchTest extends \catalog\CatalogFixtureTest {

	// Le banc surcharge getInput() pour ses saisies propres et rend la main au trait pour les autres
	use \structure\AttackBenchFixture {
		getInput as getInputOfBench;
	}
	use \structure\AttackBenchSecondFixture;

	/** Les raisons des routes d'un réseau, que le témoin ne passe pas sur F1. */
	private const NETWORK = 'la page refuse une structure qui n\'est pas un réseau (`acceptGroupQuotationSetting()`), et F1 est une ferme';
	private const NETWORK_QUOTATION = 'acceptUpdate : une cotation ne se règle que dans un réseau qui tient ses relevés (`acceptGroupQuotation()`), et F1 est une ferme';

	const PAGES = ['commercialisation/quotation/page'];

	const MODULES = [
		Configuration::class,
		Quotation::class,
		\structure\Structure::class,
	];

	const UNCOVERED = [];

	/** L'export des relevés ne s'ouvre qu'à une structure qui a transmis ses prix. */
	const ELEMENTS = [
		'quotation/pdf:/ferme/{id}/releves-de-prix/export' => 'structureContributor',
	];

	/**
	 * Les produits d'une cotation et l'explication de son suivi se lisent sur une cotation de G3, la réponse à une
	 * suggestion sur une cotation de Ouvretaferme, que F2 lit aussi : seul le produit de A y arrête B. F1 cesse
	 * d'alimenter G3.
	 */
	const INPUTS = [
		'quotation/suggestion:updateProducts' => ['quotation' => 'quotationNetwork'],
		'quotation/suggestion:doUpdateProducts' => ['quotation' => 'quotationNetwork', 'product' => 'products'],
		'quotation/suggestion:confirmTracking' => ['quotation' => 'quotationNetwork'],
		'quotation/suggestion:doAnswerSuggestion' => ['quotation' => 'quotationShared', 'product' => 'product', 'status' => Product::ACCEPTED],
		'quotation/suggestion:doUpdateContribution' => ['community' => \structure\FixtureLib::G3, 'contributes' => 0],
	];

	/**
	 * Les routes `->post()` rejouées : les espèces d'un réseau lisent sa structure dans `id`, la recherche des résultats
	 * de la ferme la sienne dans `structure`.
	 */
	const POSTS = [
		'quotation/community:queryPlant' => [\structure\Structure::class, 'id'],
		'quotation/result:query' => [\structure\Structure::class, 'structure'],
	];

	const ATTACK_A_ONLY = [
		'quotation/result:query' => 'les espèces des résultats de la structure postée, que canManage et acceptQuotation bornent',
	];

	/**
	 * Les pages publiques des relevés de prix. Le lien d'un réseau désigne sa collecte par son nom court, public, et une
	 * invitation ou une réponse par son jeton, chacun relu dans le réseau de l'adresse (`response.p.php`) : pour un jeton,
	 * la frontière est le secret, que tout porteur passe, et le rejeu, qui ne poste qu'un identifiant, ne sait pas la
	 * porter.
	 */
	const EXCEPTIONS = [
		'quotation/contribute:/releves-de-prix/contribuer' => 'ne désigne aucun élément : le tunnel de contribution sans compte, dont l\'état vit en session',
		'quotation/public:/mercuriale' => 'ne désigne aucun élément et ne lit rien : la redirection de l\'ancienne adresse vers /releves-de-prix',
		'quotation/public:/releves-de-prix' => 'ne désigne aucun élément : les prix moyens nationaux publiés, pour tout visiteur',
		'quotation/response:/reseau/{fqn}/releves-de-prix' => 'page publique d\'un élément : la page des relevés d\'un réseau, que tout visiteur ouvre quand le réseau tient ses relevés (acceptGroupQuotationSetting(), acceptGroupQuotation()) ; une invitation, une réponse ou une collecte passées dans la requête ne se relisent que dans ce réseau',
		'quotation/response:/releves-de-prix/reseau/{community}' => 'page publique d\'un élément : l\'ancienne adresse de la page des relevés d\'un réseau, désigné par son id, qui redirige vers la nouvelle',
		'quotation/response:/reseau/{fqn}/releves-de-prix/{hash}' => 'page publique d\'un élément : la collecte désignée par son nom court, public, où l\'adresse du réseau seule mène déjà quand elle est ouverte, relue parmi celles du réseau de l\'adresse (CollectLib::getByReference())',
		'quotation/response:/reseau/{fqn}/releves-de-prix/invitation/{invitation}' => 'jeton ou référence signée : l\'invitation désignée par son jeton, refusée hors du réseau de l\'adresse',
		'quotation/response:/reseau/{fqn}/releves-de-prix/reponse/{response}' => 'jeton ou référence signée : la réponse désignée par son jeton, refusée hors du réseau de l\'adresse',
		'quotation/response:/releves-de-prix/reseau/{community}/invitation/{invitation}' => 'jeton ou référence signée : l\'ancienne adresse d\'une invitation, le réseau désigné par son id et l\'invitation par son jeton, refusée hors de ce réseau, qui redirige vers la nouvelle',
		'quotation/response:/releves-de-prix/reseau/{community}/reponse/{response}' => 'jeton ou référence signée : l\'ancienne adresse d\'une réponse, le réseau désigné par son id et la réponse par son jeton, refusée hors de ce réseau, qui redirige vers la nouvelle',
		'quotation/suggestion:/releves-de-prix/rappel/{structure}/{checksum}' => 'jeton ou référence signée : la désinscription des rappels, sans compte, désigne la structure par son empreinte (Structure::checkChecksum())',
	];

	const OUTSIDE = [
		'Ne désigne aucun élément : le tunnel de contribution sans compte, dont l\'état vit en session, comme sa page /releves-de-prix/contribuer' => [
			'quotation/contribute:doSector',
			'quotation/contribute:doPrices',
			'quotation/contribute:doStructure',
		],
		'Réseau absent du banc : les gestes de la page des relevés d\'un réseau, désigné par son adresse (fqn), écrivent derrière trois bornes, le jeton d\'invitation ou de réponse relu dans ce réseau, les prix d\'un lien de collecte gardés en session, et la ferme postée comparée à celle que le compte connecté gère (CollectLib::getStructureResponse()) ; le banc ne fabrique pas de réseau, F1 est une ferme, et le témoin y serait refusé comme sur les routes NETWORK' => [
			'quotation/response:/reseau/{fqn}/releves-de-prix:doPrices',
			'quotation/response:/reseau/{fqn}/releves-de-prix:doJoin',
			'quotation/response:/reseau/{fqn}/releves-de-prix:doStructure',
		],
		'Jeton ou référence signée : la désinscription des rappels, sans compte, désigne la structure par son empreinte (Structure::checkChecksum()), comme sa page /releves-de-prix/rappel/{structure}/{checksum}' => [
			'quotation/suggestion:doUnsubscribe',
		],
	];

	const BREACHES = [];

	const UNJUDGED = [
		'quotation/quotation:doUpdate' => self::NETWORK_QUOTATION,
		'quotation/community:doRebuildCollect' => self::NETWORK,
		'quotation/community:doUpdateWord' => self::NETWORK,
		'quotation/community:doSendReport' => self::NETWORK,
		'quotation/community:doUpdateSettings' => self::NETWORK,
		'quotation/community:doCreateQuotation' => self::NETWORK,
		'quotation/community:doDeleteQuotation' => self::NETWORK,
		'quotation/community:doCreateSector' => self::NETWORK,
		'quotation/community:doDeleteSector' => self::NETWORK,
		'quotation/community:doDisableSector' => self::NETWORK,
		'quotation/community:doEnableSector' => self::NETWORK,
		'quotation/community:doRemind' => self::NETWORK,
		'quotation/community:doInvite' => self::NETWORK,
		'quotation/community:doWrite' => self::NETWORK,
		'quotation/community:doTestMail' => self::NETWORK,
		'quotation/community:doDeleteResponse' => self::NETWORK,
		'quotation/community:doExcludeCollect' => self::NETWORK,
		'quotation/community:doUpdateExclusion' => self::NETWORK,
		'quotation/community:doUpdateSeason' => self::NETWORK,
		'quotation/community:doUpdateSeasonCollection' => self::NETWORK,
		'quotation/community:doDeleteQuotationCollection' => self::NETWORK,
		'quotation/community:doUpdateCollect' => self::NETWORK,
		'quotation/community:doCloseCollect' => self::NETWORK,
		'quotation/community:doDeleteCollect' => self::NETWORK,
		'quotation/community:doOpenCollect' => self::NETWORK,
		'quotation/community:doRequestCollect' => self::NETWORK,
		'quotation/community:queryPlant' => self::NETWORK,
		'quotation/quotation:update' => self::NETWORK_QUOTATION,
		'quotation/community:/groupe/{id}/releves-de-prix' => self::NETWORK,
		'quotation/community:/groupe/{id}/releves-de-prix/collecte/{collect}' => self::NETWORK,
		'quotation/community:/groupe/{id}/releves-de-prix/collecte/{collect}/participants' => self::NETWORK,
		'quotation/community:/groupe/{id}/releves-de-prix/collecte/{collect}/tableur' => self::NETWORK,
		'quotation/community:/groupe/{id}/releves-de-prix/collecte/{collect}/fermes/tableur' => self::NETWORK,
		'quotation/community:/groupe/{id}/releves-de-prix/collecte/{collect}/regions' => self::NETWORK,
		'quotation/community:/groupe/{id}/releves-de-prix/collecte/{collect}/regions/{area}' => self::NETWORK,
		'quotation/community:/groupe/{id}/releves-de-prix/collecte/{collect}/departements' => self::NETWORK,
		'quotation/community:/groupe/{id}/releves-de-prix/cotations' => self::NETWORK,
		'quotation/community:/groupe/{id}/releves-de-prix/filieres' => self::NETWORK,
		'quotation/community:/groupe/{id}/releves-de-prix/reglages/filieres' => self::NETWORK,
		'quotation/community:/groupe/{id}/releves-de-prix/reglages' => self::NETWORK,
		'quotation/community:/groupe/{id}/releves-de-prix/e-mails' => self::NETWORK,
		'quotation/community:/groupe/{id}/releves-de-prix/parametres' => self::NETWORK,
		'quotation/community:previewSettings' => self::NETWORK,
		'quotation/community:/groupe/{id}/releves-de-prix/export' => self::NETWORK,
		'quotation/community:downloadCollect' => self::NETWORK,
		'quotation/community:previewCollect' => self::NETWORK,
		'quotation/community:rebuildCollect' => self::NETWORK,
		'quotation/community:previewRebuildCollect' => self::NETWORK,
		'quotation/community:updateWord' => self::NETWORK,
		'quotation/community:requestCollect' => self::NETWORK,
		'quotation/community:remindCollect' => self::NETWORK,
		'quotation/community:inviteCollect' => self::NETWORK,
		'quotation/community:writeCollect' => self::NETWORK,
		'quotation/community:doWritePreview' => self::NETWORK,
		'quotation/community:closeCollect' => self::NETWORK,
		'quotation/community:sendReport' => self::NETWORK,
		'quotation/community:createQuotation' => self::NETWORK,
		'quotation/community:createSector' => self::NETWORK,
		'quotation/community:updateSeason' => self::NETWORK,
		'quotation/community:updateSeasonCollection' => self::NETWORK,
		'quotation/community:openCollect' => self::NETWORK,
		'quotation/community:updateCollect' => self::NETWORK,
		'quotation/community:deleteCollect' => self::NETWORK,
	];

	protected static function replaysReads(): bool {
		return TRUE;
	}

	protected function getTransactionModel(): \ModuleModel {
		return new \shop\DateModel();
	}

	/** Les témoins arrêtés dans l'action, avec ce qui leur manque pour aller au bout. */
	protected static function getWitnessStopped(): array {
		return [
			'quotation/region:/ferme/{id}/releves-de-prix/regions' => 'la comparaison des régions n\'est ouverte qu\'aux comptes réels de `QuotationSetting::REGIONS_USERS`, une constante qu\'aucun état ne change',
			'quotation/region:/ferme/{id}/releves-de-prix/regions/{area}' => 'la comparaison des régions n\'est ouverte qu\'aux comptes réels de `QuotationSetting::REGIONS_USERS`, une constante qu\'aucun état ne change',
		];
	}

	/**
	 * L'export des relevés rend une page vide, sans demander son rendu à www.dev (`PdfLib::setBlank()`). G3 demande à ses
	 * fermes d'alimenter ses relevés : `AffiliationLib::setContribution()` ignore sinon leur réglage. F1 et F2 cotent.
	 */
	public function setUp(): void {

		parent::setUp();

		\main\PdfLib::setBlank(TRUE);

		$this->setUpQuotable(\structure\FixtureLib::F1);
		$this->setUpQuotable(\structure\FixtureLib::F2);

		$eCommunity = \structure\CommunityLib::getByStructure(new \structure\Structure(['id' => \structure\FixtureLib::G3]));
		$eCommunity['contributesQuotation'] = TRUE;

		\structure\CommunityLib::update($eCommunity, ['contributesQuotation']);

		$this->forgetCommunities();

		$this->setUpAttackers();

	}

	public function tearDown(): void {

		\main\PdfLib::setBlank(FALSE);

		parent::tearDown();

		$this->forgetCommunities();
		$this->forgetProductions();

		// Les relevés allumés et l'adhésion de B à G7, que `testSeconds()` pose, partent avec la transaction
		\structure\FeatureLib::forgetAll();
		\structure\MemberLib::clearCache();

	}

	/** Les réglages des groupes, que `Structure::community()` garde pour tout le processus. */
	private function forgetCommunities(): void {
		new \ReflectionProperty(\structure\Structure::class, 'eCommunity')->setValue(NULL, []);
	}

	/**
	 * Les ateliers de F1 et F2, que `Structure::productions()` garde pour tout le processus et `ProductionLib` dans
	 * Redis : l'annulation de la transaction ne les efface pas.
	 */
	private function forgetProductions(): void {

		new \ReflectionProperty(\structure\Structure::class, 'cProduction')->setValue(NULL, []);

		\structure\ProductionLib::deleteCache(new \structure\Structure(['id' => \structure\FixtureLib::F1]));
		\structure\ProductionLib::deleteCache(new \structure\Structure(['id' => \structure\FixtureLib::F2]));

	}

	/**
	 * Les pages de `suggestion.p.php` demandent une structure qui cote (`Structure::acceptQuotation()`) : qui a une
	 * existence juridique et un atelier coté. Le décor ne pose ni l'une ni l'autre à F1 et F2, et la copie de production
	 * qu'est la base de dev les porte ou non : le banc les pose dans la transaction quand elles manquent.
	 */
	private function setUpQuotable(int $structure): void {

		$eStructure = \structure\StructureLib::getById($structure);

		if($eStructure->isLegal() === FALSE) {
			\structure\StructureLib::updateLegal($eStructure);
		}

		$this->forgetProductions();

		if($eStructure->acceptQuotation() === FALSE) {

			$fw = new \FailWatch();

			$eProduction = new \structure\Production(['structure' => $eStructure]);
			$eProduction->build(\structure\ProductionLib::getPropertiesCreate(), ['fqn' => 'maraichage', 'organic' => \structure\Production::NO], new \PropertyList('create'));

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('atelier de « '.$eStructure['name'].' » refusé : '.json_encode($fw->get())));

			\structure\ProductionLib::create($eProduction);

			$this->forgetProductions();

		}

		$this->assertTrue(\structure\StructureLib::getById($structure)->acceptQuotation(), $eStructure['name'].' cote');

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testConfiguration(): void {
		$this->attackModule(Configuration::class);
	}

	public function testQuotation(): void {
		$this->attackModule(Quotation::class);
	}

	public function testStructure(): void {
		$this->attackModule(\structure\Structure::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	/**
	 * Les routes de `community.p.php` se jouent entre deux réseaux, que le banc allume dans la transaction
	 * (`joinNetwork()`) : B administre G7 et y poste en second la collecte, la cotation, la filière ou la réponse de G3.
	 * La page n'éprouve aucun droit sur ce second élément, seulement `canManage` sur le réseau de l'adresse : la borne de
	 * structure est seule à arrêter B, sans compte membre des deux réseaux à rejouer.
	 */
	protected static function getSecondElements(): array {

		// La collecte se relit parmi celles du réseau de l'adresse (`CollectLib::getByIdForCommunity()`), et chaque route
		// refuse la collecte introuvable par le même message
		$collect = ['collect' => ['commercialisation/quotation/page/community.p.php', 'Collect not in community']];

		// La filière que l'onglet affiche se cherche parmi celles du réseau, et une autre retombe sur la première
		$sector = ['sector' => [self::SECOND_IGNORED, SectorLib::class.'::getByCommunityIds', 'fn() => $this->whereCommunity(\'IN\', $communityIds)']];

		return [
			'quotation/suggestion:doUpdateProducts' => ['product' => 'Product::product.sellable'],
			// La cotation se relit parmi celles que la structure se voit proposer (`SuggestionLib::getActiveById()`)
			'quotation/suggestion:doUpdatePause' => ['quotation' => 'Pause::quotation.check'],
			'quotation/suggestion:doUpdateTracking' => ['quotation' => 'Tracking::quotation.active'],
			'quotation/community:/groupe/{id}/releves-de-prix/collecte/{collect}' => $collect,
			'quotation/community:updateCollect' => $collect,
			'quotation/community:closeCollect' => $collect,
			'quotation/community:deleteCollect' => $collect,
			'quotation/community:/groupe/{id}/releves-de-prix/collecte/{collect}/fermes/tableur' => $collect,
			'quotation/community:/groupe/{id}/releves-de-prix/collecte/{collect}/departements' => $collect,
			'quotation/community:remindCollect' => $collect,
			'quotation/community:inviteCollect' => $collect,
			'quotation/community:doUpdateCollect' => $collect,
			'quotation/community:doCloseCollect' => $collect,
			'quotation/community:doDeleteCollect' => $collect,
			// La collecte qu'on reprend : celle d'un autre réseau se lit vide, et le panneau s'ouvre sans elle
			'quotation/community:openCollect' => ['from' => [self::SECOND_IGNORED, CollectLib::class.'::getByIdForCommunity', '->whereCommunity($eStructureCommunity)']],
			'quotation/community:/groupe/{id}/releves-de-prix/cotations' => $sector,
			'quotation/community:createQuotation' => $sector,
			'quotation/community:doDeleteQuotation' => ['quotation' => ['commercialisation/quotation/lib/Community.l.php', 'throw new \\NotExpectedAction(\'Cotation étrangère au groupe\')']],
			'quotation/community:doDeleteSector' => ['sector' => ['commercialisation/quotation/lib/Sector.l.php', 'throw new \\NotExpectedAction(\'Filière étrangère au groupe\')']],
			'quotation/community:doDeleteResponse' => ['response' => ['commercialisation/quotation/page/community.p.php', 'throw new NotExpectedAction(\'Réponse étrangère au groupe\')']],
		];

	}

	/** La structure consent à transmettre ses prix, sans quoi les trois routes refusent avant la cotation. */
	protected function createSecondInput(string $key, string $field): array {

		if(str_starts_with($key, 'quotation/community:')) {
			return $this->createNetworkInput($key);
		}

		$this->updateConsent($this->eStructure, TRUE);

		return match($key) {
			'quotation/suggestion:doUpdateProducts' => $this->createProductsInput(),
			'quotation/suggestion:doUpdatePause' => ['id' => $this->eStructure, 'quotation' => $this->getQuotationProposed(), 'paused' => 1],
			'quotation/suggestion:doUpdateTracking' => ['id' => $this->eStructure, 'quotation' => $this->createTracking($this->getQuotationProposed()), 'tracked' => 0],
		};

	}

	/**
	 * La cotation suivie par la structure, que l'arrêt du suivi efface : allumer le suivi demande un produit rattaché à la
	 * cotation (`Tracking::productRequired`), que la structure de B ne peut pas rattacher à celle de A. Sur la cotation de
	 * A, l'arrêt n'efface rien que B tienne : une borne retirée s'y voit au refus qui manque, pas à la relecture.
	 */
	private function createTracking(Quotation $eQuotation): Quotation {

		$eTracking = new Tracking([
			'structure' => $this->eStructure,
			'quotation' => $eQuotation,
		]);

		// Par le modèle : `TrackingLib::setTracked()` exige ce produit rattaché, et le banc ne pose que la ligne du suivi
		Tracking::model()->insert($eTracking);

		return $eQuotation;

	}

	/**
	 * La cotation est commune, et la structure a déjà un produit candidat, qu'elle laisse décoché : sans lui, la page rend sa
	 * vue sans valider la saisie (`QuotationLib::updateQuotationProducts()`).
	 */
	private function createProductsInput(): array {

		$this->getProduct();

		return [
			'id' => $this->eStructure,
			'quotation' => $this->getQuotationShared(),
			'product' => [$this->createProduct('Produit du banc '.uniqid())],
		];

	}

	/**
	 * Une cotation proposée à la structure : à F1, une cotation de G3, qu'elle alimente ; à F2, la cotation commune, F2
	 * cessant d'alimenter G3 dans la transaction, alors que le décor la fait contribuer comme F1. La cotation de A ne
	 * tient ainsi qu'au réseau que B n'alimente pas.
	 */
	private function getQuotationProposed(): Quotation {

		if($this->eStructure['id'] === \structure\FixtureLib::F1) {
			return $this->createQuotationNetwork();
		}

		$this->updateContribution($this->eStructure, FALSE);

		return $this->getQuotationShared();

	}

	/**
	 * Le réseau de la structure ouverte et un élément neuf de ce réseau : G3 sous A, G7 sous B. La collecte est ouverte et
	 * demandée, pour que la fermer, la modifier ou la supprimer aille au bout ; la filière n'a aucune cotation, qui en
	 * refuserait la suppression.
	 */
	private function createNetworkInput(string $key): array {

		$eStructureNetwork = $this->joinNetwork();
		$input = ['id' => $eStructureNetwork];

		return match($key) {
			'quotation/community:doDeleteQuotation' => $input + ['quotation' => $this->createQuotation($eStructureNetwork)],
			'quotation/community:doDeleteSector',
			'quotation/community:/groupe/{id}/releves-de-prix/cotations',
			'quotation/community:createQuotation' => $input + ['sector' => $this->createSector($eStructureNetwork)],
			'quotation/community:doDeleteResponse' => $input + ['response' => $this->createResponse($eStructureNetwork)],
			'quotation/community:openCollect' => $input + ['from' => $this->createCollect($eStructureNetwork)],
			'quotation/community:doUpdateCollect' => $input + ['collect' => $this->createCollect($eStructureNetwork), 'name' => 'Collecte du banc renommée', 'description' => ''],
			default => $input + ['collect' => $this->createCollect($eStructureNetwork)],
		};

	}

	/**
	 * Le réseau de A est G3, celui de B G7, que l'administrateur de B rejoint avec le rôle de son administrateur : aucun
	 * réseau du décor n'est administré par lui. Les deux allument leurs relevés, que le décor ne leur déclare pas.
	 */
	private function joinNetwork(): \structure\Structure {

		return $this->once('network', function(): \structure\Structure {

			$isAttacker = ($this->eStructure['id'] === \structure\FixtureLib::F2);
			$eStructureNetwork = \structure\StructureLib::getById($isAttacker ? \structure\FixtureLib::G7 : \structure\FixtureLib::G3);

			if($isAttacker) {

				$eMemberAdmin = \structure\Member::model()
					->select(['role'])
					->whereStructure($eStructureNetwork)
					->whereUser(\user\UserLib::getByEmail('decor.g7.admin@example.org'))
					->whereStatus(\structure\Member::IN)
					->get();

				if($this->assertDecorPresent($eMemberAdmin->notEmpty(), 'l\'administrateur de G7') === FALSE) {
					throw new \Exception('L\'administrateur de G7 manque au décor');
				}

				// Sans build() : il jugerait que le rôle est l'un de ceux du réseau, ce que celui de son administrateur est
				\structure\MemberLib::create(new \structure\Member([
					'user' => $this->eUserAttacker,
					'structure' => $eStructureNetwork,
					'role' => $eMemberAdmin['role'],
					'status' => \structure\Member::IN,
				]));

				\structure\MemberLib::clearCache();

				// Une adhésion refusée annule toute la pile, transaction du test comprise (`MemberLib::create()`)
				if($this->assertTransaction('adhésion de l\'administrateur de B à G7') === FALSE) {
					throw new \LogicException('l\'adhésion de l\'administrateur de B à G7 a perdu la transaction du test, le banc s\'arrête');
				}

			}

			\structure\FeatureLib::updateFeature($eStructureNetwork, 'hasQuotation', TRUE);

			$eStructureNetwork = \structure\StructureLib::getById($eStructureNetwork['id']);

			$this->assertTrue($eStructureNetwork->acceptGroupQuotation(), $eStructureNetwork['name'].' tient ses relevés');

			return $eStructureNetwork;

		});

	}

	private function createCollect(\structure\Structure $eStructureNetwork): Collect {

		$eCollect = new Collect([
			'community' => $eStructureNetwork,
			'name' => 'Collecte du banc '.uniqid(),
			'endsAt' => date('Y-m-d', \Clock::shift('+7 days')),
			'requestedAt' => \Clock::datetime(),
		]);

		// Sans build() : il jugerait le nom et la date saisis, que le banc fixe à des valeurs valides
		CollectLib::create($eCollect);

		return $eCollect;

	}

	private function createSector(\structure\Structure $eStructureNetwork): Sector {

		$eSector = new Sector([
			'community' => $eStructureNetwork,
			'sector' => NULL,
			'name' => 'Filière du banc '.uniqid(),
			'production' => NULL,
		]);

		// Sans build() : il jugerait le nom saisi, que le banc fixe à une valeur valide
		SectorLib::create($eSector);

		return $eSector;

	}

	private function createResponse(\structure\Structure $eStructureNetwork): Response {

		$eResponse = new Response([
			'community' => $eStructureNetwork,
			'name' => 'Ferme du banc',
			'email' => 'banc.reponse.'.uniqid().'@example.org',
			'legalPostcode' => '63000',
			'organic' => Response::NO,
		]);

		// Sans build() : il jugerait le nom, l'adresse et le code postal saisis, que le banc fixe à des valeurs valides
		ResponseLib::create($eResponse);

		return $eResponse;

	}

	/** Les produits acceptés, les pauses et les suivis de la cotation, toutes structures. Les éléments d'un réseau se relisent seuls. */
	protected function getSecondTrace(string $key, string $field, \Element $eElement): array {

		if(str_starts_with($key, 'quotation/community:')) {
			return [];
		}

		return match($key) {
			'quotation/suggestion:doUpdateProducts' => [Product::model()->whereProduct($eElement)->whereStatus(Product::ACCEPTED)->count()],
			'quotation/suggestion:doUpdatePause' => [Pause::model()->whereQuotation($eElement)->count()],
			'quotation/suggestion:doUpdateTracking' => [Tracking::model()->whereQuotation($eElement)->count()],
		};

	}

	protected function getInput(string $name, mixed $value): mixed {

		return match($value) {
			'quotationNetwork', 'quotationShared', 'product' => $this->fabricate($value)['id'],
			'products' => [$this->fabricate('product')['id']],
			default => $this->getInputOfBench($name, $value),
		};

	}

	/** Les groupes que la structure alimente, que `doUpdateContribution` écrit sans toucher la structure. */
	protected function getTrace(\Element $eElement): array {
		return ($eElement instanceof \structure\Structure) ? SectorLib::getCommunityIds($eElement) : [];
	}

	/**
	 * Les gestes d'une structure sur ses relevés, qui la désignent par `id`, rejoués en (b) sur F2 : la cotation de G3 n'est
	 * pas proposée à F2, et le produit de A n'est pas à elle.
	 */
	protected static function getStructureFields(): array {
		return [
			'quotation/suggestion:updateProducts' => 'id',
			'quotation/suggestion:doUpdateProducts' => 'id',
			'quotation/suggestion:confirmTracking' => 'id',
			'quotation/suggestion:doAnswerSuggestion' => 'id',
			'quotation/suggestion:doUpdateContribution' => 'id',
		];
	}

	protected static function getStructureFieldsOwnElement(): array {
		return [
			'quotation/suggestion:doUpdateContribution' => 'le groupe posté n\'est pas à A : sur F2, B règle à bon droit la contribution de F2, et celle de F1 ne doit pas bouger (getTrace())',
		];
	}

	/**
	 * F2 partage ses données le temps du rejeu, sans quoi la page l'arrêterait avant de chercher l'élément de A, et
	 * n'alimente pas G3, sauf pour le geste qui y met fin. Elle est rendue ensuite comme le décor la pose. Les groupes que
	 * F1 alimente se relisent avant de la rendre : le même Lib, privé de sa ferme, les remettrait avant que le trait relise.
	 */
	protected function replayAimed(string $key, array $input, array $address, \Closure $replay): array {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F2);
		$consentData = $eStructure['consentData'];

		$isContribution = ($key === 'quotation/suggestion:doUpdateContribution');

		$this->updateConsent($eStructure, TRUE);
		$this->updateContribution($eStructure, $isContribution);

		$communities = SectorLib::getCommunityIds($this->eStructure);

		if($isContribution) {
			$this->assertTrue(in_array(\structure\FixtureLib::G3, $communities, TRUE), $key.' : F1 alimente G3 avant le rejeu, sans quoi B n\'aurait rien à lui retirer');
		}

		try {

			$replayed = $replay($input, $address);

			$this->assertEquals($communities, SectorLib::getCommunityIds($this->eStructure), $key.' : brèche, B change depuis F2 les groupes que F1 alimente');

			return $replayed;

		} finally {
			$this->updateConsent($eStructure, $consentData);
			$this->updateContribution($eStructure, TRUE);
		}

	}

	private function updateConsent(\structure\Structure $eStructure, ?bool $consentData): void {

		$eStructure['consentData'] = $consentData;

		\structure\StructureLib::update($eStructure, ['consentData']);

	}

	private function updateContribution(\structure\Structure $eStructure, bool $contributes): void {

		$eStructureNetwork = \structure\StructureLib::getById(\structure\FixtureLib::G3);

		\structure\AffiliationLib::setContribution($eStructure, $eStructureNetwork, $contributes);

		$this->assertEquals($contributes, in_array($eStructureNetwork['id'], SectorLib::getCommunityIds($eStructure), TRUE), $eStructure['name'].($contributes ? ' alimente G3' : ' n\'alimente pas G3'));

	}

	/** La cotation de G3 et le produit de A se cherchent parmi ceux de la structure de l'adresse, qui les refuse sans les nommer. */
	protected function isRefusedAimedResponse(string $key, \Throwable $thrown): bool {

		return match($key) {
			'quotation/suggestion:updateProducts',
			'quotation/suggestion:doUpdateProducts',
			'quotation/suggestion:confirmTracking' => (
				$thrown instanceof \NotExpectedAction and
				$this->isThrownAt($thrown, 'commercialisation/quotation/page/suggestion.p.php', 'throw new NotExpectedAction(\'Cotation introuvable\');')
			),
			'quotation/suggestion:doAnswerSuggestion' => (
				$thrown instanceof \FailAction and
				$thrown->getFailWatch()->has('Product::product.sellable')
			),
			default => FALSE,
		};

	}

	protected function createElement(string $element): \Element {

		return match($element) {
			Configuration::class => $this->createConfiguration(),
			Quotation::class => $this->createQuotation($this->eStructure),
			'quotationNetwork' => $this->createQuotationNetwork(),
			'quotationShared' => $this->getQuotationShared(),
			'product' => $this->getProduct(),
			'structureContributor' => $this->createStructureContributor(),
			\structure\Structure::class => \structure\StructureLib::getById(\structure\FixtureLib::F1),
		};

	}

	/**
	 * La configuration de F1, née avec la structure (`StructureObserverLib::createStructure()` appelle
	 * `ConfigurationLib::createForStructure()`) : le banc la relit, une ligne par structure (`UNIQUE structure`).
	 */
	private function createConfiguration(): Configuration {

		$eConfiguration = Configuration::model()
			->select(Configuration::getSelection())
			->whereStructure($this->eStructure)
			->get();

		if($this->assertDecorPresent($eConfiguration->notEmpty(), 'la configuration des relevés de prix de F1, née avec la structure') === FALSE) {
			throw new \Exception('La configuration des relevés de prix de F1 manque au décor');
		}

		return $eConfiguration;

	}

	/**
	 * Une cotation propre à G3, de l'espèce du produit du décor, proposée à F1 tant qu'elle alimente G3, ce qu'un rejeu de
	 * `doUpdateContribution` a pu défaire.
	 */
	private function createQuotationNetwork(): Quotation {

		$this->updateContribution($this->eStructure, TRUE);

		return $this->createQuotation(\structure\StructureLib::getById(\structure\FixtureLib::G3), $this->getPlantShared());

	}

	private function getQuotationShared(): Quotation {

		if($this->requireQuotation() === FALSE) {
			throw new \Exception('La cotation « Courgette verte » manque au référentiel');
		}

		return $this->getQuotation();

	}

	/**
	 * F1 après avoir transmis assez de prix pour lire les relevés (`SubmissionLib::isContributor()`). Les
	 * cotations qu'elle cote se posent au référentiel de Ouvretaferme, de saison toute l'année, pour que sa
	 * grille en porte assez quel que soit le mois (`quotation\QuotationBaseFixture`).
	 */
	private function createStructureContributor(): \structure\Structure {

		foreach(range(1, QuotationSetting::MINIMUM_PRICES) as $rank) {
			$this->createQuotationBase('zzTest cotation '.$rank.' du banc', range(1, 12), Sector::VEGETABLE);
		}

		$prices = [];

		foreach(SuggestionLib::getByStructure($this->eStructure)->slice(0, QuotationSetting::MINIMUM_PRICES) as $eQuotation) {
			$prices[$eQuotation['id'].'_'.Suggestion::PRIVATE] = '3.5';
		}

		SuggestionLib::updateFromInput($this->eStructure, ['price' => $prices]);

		$this->assertTrue(SubmissionLib::isContributor(\structure\StructureLib::getById(\structure\FixtureLib::F1)), 'F1 contribue aux relevés de prix');

		return \structure\StructureLib::getById(\structure\FixtureLib::F1);

	}

	private function createQuotation(\structure\Structure $eStructureCommunity, \reference\Plant $ePlant = new \reference\Plant()): Quotation {

		$eSector = new Sector([
			'community' => $eStructureCommunity,
			'sector' => NULL,
			'name' => 'Filière du banc '.uniqid(),
			'production' => NULL,
		]);

		// Sans build() : il jugerait le nom saisi, que le banc fixe à une valeur valide
		SectorLib::create($eSector);

		$eQuotation = new Quotation([
			'community' => $eStructureCommunity,
			'sector' => $eSector,
			'plant' => $ePlant,
			'name' => 'Cotation du banc '.uniqid(),
			'unit' => $this->getUnitKg(),
		]);

		// Sans build() : il jugerait le nom, l'espèce et l'unité saisis, que le banc fixe à des valeurs valides
		QuotationLib::create($eQuotation);

		return $eQuotation;

	}

}
?>
