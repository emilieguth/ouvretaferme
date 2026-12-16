<?php
namespace structure;

class StructureLib extends StructureCrud {

	use \Notifiable;

	const VAT_ZONE_CHANGE = 'structureVatZoneChange';

	// Les changements de zone de TVA écrits et pas encore validés en base, par structure : sous la
	// transaction d'un appelant, le commit() d'update() ne valide rien (`depositVatZoneChange()`)
	private static array $vatZoneChanges = [];

	// Le dernier envoi à l'annuaire des entreprises du processus, sous un `$interval` (`getCompanyApiRequest()`)
	private static float $companyApiLast = 0.0;

	public static function getPropertiesCreate(?string $origin = NULL): \Closure {

		return function(Structure $e) {

			$e->expects(['type']);

			$properties = [];

			if($e['type'] === Structure::COMMUNITY) {
				$properties[] = 'communityType';
			}

			if($e['type'] === Structure::PRODUCER) {
				$properties[] = 'producerType';
			}

			$properties = array_merge($properties, ['isLegal', 'name', 'legalEmail', 'legalCountry', 'startedAt']);

			if($e->acceptMarks()) {
				$properties[] = 'organic';
				$properties[] = 'qualities';
			}

			return $properties;

		};
	}

	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {

		return function(Structure $e) {

			$properties = [];

			if($e->acceptUpdateProducerType()) {
				$properties[] = 'producerType';
			}

			$properties = array_merge($properties, ['name', 'legalEmail']);

			// Le téléphone ne sert qu'aux documents de vente, que seule une structure légale émet
			if(
				$e->isLegal() and
				$e->acceptDocuments()
			) {
				$properties[] = 'phone';
			}

			if($e->acceptPresentation()) {
				$properties = array_merge($properties, ['description', 'startedAt', 'url']);
			}

			if($e->acceptMarks()) {
				$properties[] = 'organic';
				$properties[] = 'qualities';
			}

			if(
				$e->isLegal() and
				$e->isVerifiedCountry()
			) {

				if($e->isLegalInfo()) {

					$properties[] = 'legalCategory';

					if(StructureSetting::$legalOpen) {
						$properties = array_merge($properties, ['legalName', 'legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity']);
					}

					if(StructureSetting::$legalOpen and $e->isFrance()) {
						$properties[] = 'siret';
					}

				}

			} else {
				$properties[] = 'legalCountry';
			}

			return $properties;

		};

	}

	public static function getPropertiesLegal(Structure $e): array {

		if(StructureSetting::$legalOpen) {
			$properties = ['legalName', 'legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity', 'legalCategory'];
		} else {
			$properties = ['legalCategory'];
		}

		// Le pays reste à choisir tant qu'il n'est pas vérifié, même identité fermée : c'est le passage que demande
		// `validateVerified()`, et l'identité fictive le vérifie en France en se posant.
		if($e->isVerifiedCountry() === FALSE) {
			$properties[] = 'legalCountry';
			$properties[] = 'verifiedCountry';
		}

		if(StructureSetting::$legalOpen and $e->isFrance()) {
			$properties[] = 'siret';
		}

		return $properties;

	}

	/**
	 * Le nom sans ses contrôles de sens d'écriture, U+202A à U+202E et U+2066 à U+2069 : invisibles,
	 * ils retournent l'affichage de ce qui les suit, partout où le nom se lit (listes, courriels,
	 * site public), et personne ne peut les voir pour les retirer. Ils partent donc sans message.
	 *
	 * Les autres caractères de format restent (U+200B, U+00AD, U+FEFF) : ils ne retournent rien, et
	 * les liants U+200C et U+200D composent les emojis et l'écriture de certaines langues. Un octet qui
	 * n'est pas de l'UTF-8 fait échouer le motif sans rien remplacer : `NULL` le dit à l'appelant.
	 */
	public static function removeDirectionControls(string $name): ?string {
		return preg_replace('/[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $name);
	}

	public static function getOnline(): \Collection {

		static $ccStructureOnline = [];

		$eUserOnline = \user\ConnectionLib::getOnline();
		$key = $eUserOnline->empty() ? 0 : $eUserOnline['id'];

		// Les structures que les adhésions du compte désignent, et aucune autre, avec les fonctionnalités de chacune
		if(isset($ccStructureOnline[$key]) === FALSE) {

			$structures = MemberLib::getStructureIdsByUser($eUserOnline);

			$ccStructureOnline[$key] = self::getByUser(
				$eUserOnline,
				withFeature: TRUE,
				index: ['type', 'id'],
				structures: $structures
			);

		}

		// Une session bornée aux structures d'un formulaire signé ou d'un jeton de l'API ne voit qu'elles, filtrées après le
		// mémo comme les adhésions (`MemberLib::getOnline()`) ; les scopes ne bornent que les droits, portés par les adhésions.
		$structures = \user\ConnectionLib::getRestrictedStructures();

		if($structures === NULL) {
			return $ccStructureOnline[$key];
		}

		$ccStructure = new \Collection()->setDepth(2);

		foreach($ccStructureOnline[$key] as $type => $cStructure) {

			$cStructureRestricted = $cStructure->find(fn(Structure $eStructure) => in_array($eStructure['id'], $structures, TRUE));

			if($cStructureRestricted->notEmpty()) {
				$ccStructure[$type] = $cStructureRestricted;
			}

		}

		return $ccStructure;

	}

	/**
	 * Les types d'une collection rangée par type, ceux de producteur d'abord (décidé le 2026-11-13) :
	 * l'accueil range ses favorites et son lanceur dans cet ordre, et le sélecteur de structure ses favorites.
	 */
	public static function sortTypes(\Collection $ccStructure): array {

		$types = array_keys($ccStructure->getArrayCopy());
		usort($types, fn(string $typeA, string $typeB) => ($typeB === Structure::PRODUCER) <=> ($typeA === Structure::PRODUCER));

		return $types;

	}

	public static function getForMigrate(int $until = \data\MigrateLib::VERSION): \Collection {

		return Structure::model()
			->select(StructureElement::getSelection())
			->whereVersion('<', $until * 10)
			->sort([
				'id' => SORT_ASC
			])
			->getCollection();

	}


	/**
	 * Ramène sous la version donnée les structures qui l'ont passée, et rend leur nombre (`data/migrate
	 * replay=<N>`, en dev seulement). Une version en +5 a une migration en cours, que `MigrateLib::live()`
	 * ne reprend jamais, et reste telle. Une écriture de masse, d'où le tableau de valeurs.
	 */
	public static function rewindVersion(int $version, Structure $e = new Structure()): int {

		return Structure::model()
			->whereId($e, if: $e->notEmpty())
			->whereVersion('>', $version)
			->where('version % 10 = 0')
			->update([
				'version' => $version
			]);

	}

	public static function checkCharter(array $input): void {

		if(var_filter($input['charter'] ?? NULL, 'bool') === FALSE) {
			Structure::fail('charter.accepted');
		}

	}

	/**
	 * Les fermes de ce groupe dont cette personne est administratrice aujourd'hui.
	 *
	 * Ce n'est pas « celles qu'elle y a mises », et la nuance porte : le périmètre appartient au
	 * couple (ferme, groupe) et non au triplet, donc la carte qui l'affiche et le geste qui la
	 * retire valent pour la ferme, quel que soit l'associé qui l'a rattachée. C'est déjà le
	 * contrôle de doRemoveStructure(), qui exige d'être administrateur maintenant et se moque de
	 * savoir qui a rattaché — un écran bâti sur l'auteur proposait donc un geste que l'action
	 * refusait, à qui a perdu son rôle depuis.
	 *
	 * Le périmètre accumulé entre associés vient de getStructuresByCommunity() et n'est pas relu
	 * ici : deux lectures du même périmètre finiraient par diverger sur l'une des deux.
	 */
	public static function getSharedByUser(\user\User $eUser, Structure $eStructureCommunity): \Collection {

		return self::findSharedByUser($eUser, AffiliationLib::getStructuresByCommunity($eStructureCommunity, $eUser));

	}

	/**
	 * Le choix de getSharedByUser(), parmi des fermes déjà regroupées par
	 * `AffiliationLib::groupByStructure()` : le gabarit d'un groupe lit les rattachements une
	 * fois pour son rail et pour ce menu.
	 */
	public static function findSharedByUser(\user\User $eUser, \Collection $cStructure): \Collection {

		if($cStructure->empty()) {
			return $cStructure;
		}

		$administered = self::getAdministeredIds($eUser, $cStructure);

		return $cStructure
			->find(fn($eStructure) => in_array($eStructure['id'], $administered))
			->sort(['name' => SORT_ASC]);

	}

	/**
	 * Parmi ces fermes, celles que cette personne administre — le rôle d'aujourd'hui, pas celui
	 * qu'elle avait au rattachement.
	 */
	private static function getAdministeredIds(\user\User $eUser, \Collection $cStructure): array {

		return Structure::model()
			->join(Member::model(), 'm1.id = m2.structure')
			->join(Role::model(), 'm2.role = m3.id')
			->select(['id'])
			->where('m1.id', 'IN', $cStructure)
			->where('m2.user', $eUser)
			->where('m2.status', Member::IN)
			->where('m2.structureStatus', Member::ACTIVE)
			->where('m3.admin', TRUE)
			->getCollection()
			->getIds();

	}

	/**
	 * Les fermes que cette personne peut encore apporter à ce groupe.
	 *
	 * L'anti-jointure ignore l'auteur : une ferme déjà rattachée par un associé n'est plus à
	 * partager, elle est partagée. La proposer rouvrirait, au nom d'un second associé de bonne
	 * foi, le périmètre que le premier avait fermé.
	 */
	public static function getShareableByUser(\user\User $eUser, Structure $eStructureCommunity): \Collection {

		return Structure::model()
			->join(Member::model(), 'm1.id = m2.structure')
			->join(Affiliation::model(), 'm1.id = m3.structureProducer AND m3.structureCommunity = '.Affiliation::model()->format($eStructureCommunity), 'LEFT')
			->join(Role::model(), 'm2.role = m4.id')
			->select(Structure::getSelection())
			->where('m1.type', Structure::PRODUCER)
			->where('m1.producerType', 'NOT IN', StructureSetting::PRODUCER_TYPES_COLLECTIVE)
			->where('m1.status', Structure::ACTIVE)
			->where('m2.user', $eUser)
			->where('m2.status', Member::IN)
			->where('m2.structureStatus', Member::ACTIVE)
			->where('m3.id IS NULL')
			->where('m4.admin', TRUE)
			->sort(['m1.name' => SORT_ASC])
			->getCollection(index: 'id');

	}

	public static function getInstalledSql(): \Sql {

		// Pas Structure::model() : la requête qui cite celle-ci peut être en train d'employer le singleton.
		return new StructureModel()
			->select(['id'])
			->whereType(Structure::PRODUCER)
			->whereProducerType(Structure::REAL)
			->whereId('NOT IN', StructureSetting::FIXTURE_STRUCTURES)
			->getSql();

	}

	public static function checkInstalled(Structure $eStructure): bool {

		if($eStructure->isInstalled()) {
			return TRUE;
		}

		Structure::fail('notInstalled', ['producerType' => $eStructure->producerType()]);

		return FALSE;

	}

	/**
	 * Le décor est désigné par `StructureSetting::FIXTURE_STRUCTURES` et non par `producerType` : ses
	 * fermes sont `REAL`, pour franchir les mêmes gardes qu'une ferme installée.
	 */
	public static function getNotInstalledSql(): \Sql {

		return new StructureModel()
			->select(['id'])
			->or(
				fn() => $this
					->whereType(Structure::PRODUCER)
					->whereProducerType('!=', Structure::REAL),
				fn() => $this->whereId('IN', StructureSetting::FIXTURE_STRUCTURES)
			)
			->getSql();

	}

	/**
	 * Les fermes école du site.
	 *
	 * La liste des identifiants vient de `StructureSetting::SCHOOL_STRUCTURES` et non d'une
	 * requête sur `producerType` : le statut de ferme école est une décision de déploiement, pas
	 * un état qu'on découvre. La conséquence est assumée — une structure `SCHOOL` absente de la
	 * constante n'apparaît nulle part et le script refuse de la mettre à jour.
	 *
	 * Le `producerType` reste vérifié ici : la constante dit lesquelles, la colonne dit qu'elles
	 * le sont bien. Une des deux qui mentirait se verrait, plutôt que d'ouvrir une ferme réelle.
	 */
	public static function getSchools(): \Collection {

		if(StructureSetting::SCHOOL_STRUCTURES === []) {
			return new \Collection();
		}

		return Structure::model()
			->select(Structure::getSelection())
			->whereId('IN', array_keys(StructureSetting::SCHOOL_STRUCTURES))
			->whereType(Structure::PRODUCER)
			->whereProducerType(Structure::SCHOOL)
			->whereStatus(Structure::ACTIVE)
			->sort(['name' => SORT_ASC])
			->getCollection(index: 'id');

	}

	public static function getProjectByCommunity(Structure $eStructureCommunity): \Collection {

		if($eStructureCommunity['communityType'] === Structure::ACCOUNTING) {
			return new \Collection();
		}

		return Structure::model()
			->select(Structure::getSelection())
			->whereParent($eStructureCommunity)
			->whereProducerType(Structure::PROJECT)
			->whereStatus(Structure::ACTIVE)
			->sort(['name' => SORT_ASC])
			->getCollection();

	}

	// `$structures` borne la lecture à ces identifiants (`getOnline()`)
	public static function getByUser(\user\User $eUser, ?string $type = NULL, bool $withFeature = FALSE, array $index = ['id'], ?array $structures = NULL): \Collection {

		if($withFeature) {

			Structure::model()->select([
				'feature' => Feature::model()
					->select(Feature::getSelection())
					->delegateElement('structure')
			]);

		}

		return Structure::model()
			->join(Member::model(), 'm1.id = m2.structure')
			->select(Structure::getSelection())
			->where('m1.type', $type, if: $type !== NULL)
			->where('m1.id', 'IN', $structures, if: $structures !== NULL)
			->where('m2.user', $eUser)
			->where('m2.status', Member::IN)
			// Une AMAP fermée reste à son équipe tant qu'elle sert ce qui court, ce que dit l'adhésion
			// (`update()`). Les autres structures se lisent sur leur statut : une structure fermée sans
			// propager le sien, comme la démo, garde des adhésions ouvertes.
			->where(new \Sql('(m1.status = '.Structure::model()->format(Structure::ACTIVE).' OR (m1.type = '.Structure::model()->format(Structure::AMAP).' AND m2.structureStatus = '.Member::model()->format(Member::ACTIVE).'))'))
			->sort(new \Sql('FIELD(type, "'.Structure::PRODUCER.'", "'.Structure::SHOP.'", "'.Structure::AMAP.'"), m1.id ASC'))
			->getCollection(NULL, NULL, $index);

	}

	/**
	 * Les structures où la personne gère les ventes (`MemberLib::getSellingModel()`) et que l'API sert, celles que la
	 * caisse mobile lui propose. Deux requêtes : la jointure de l'adhésion et du rôle cite ses alias en clair, qu'une
	 * sous-requête renommerait.
	 */
	public static function getSellingByUser(\user\User $eUser): \Collection {

		$cStructureSelling = MemberLib::getSellingModel()
			->where('m1.user', $eUser)
			->getColumn('structure');

		if($cStructureSelling->empty()) {
			return new \Collection();
		}

		return Structure::model()
			->select(Structure::getSelection())
			->whereId('IN', $cStructureSelling)
			->whereStatus(Structure::ACTIVE)
			->sort(['name' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection()
			->find(fn(Structure $eStructure) => $eStructure->acceptApi());

	}

	public static function hasProducerByUser(\user\User $eUser): bool {

		return Structure::model()
			->join(Member::model(), 'm1.id = m2.structure')
			->where('m1.type', Structure::PRODUCER)
			->where('m1.producerType', 'NOT IN', StructureSetting::PRODUCER_TYPES_COLLECTIVE)
			->where('m1.status', Structure::ACTIVE)
			->where('m2.user', $eUser)
			->where('m2.status', Member::IN)
			->exists();

	}

	public static function countByUser(\user\User $eUser): int {

		return Structure::model()
			->join(Member::model(), 'm1.id = m2.structure')
			->select(Structure::getSelection())
			->where('m2.user', $eUser)
			->where('m1.status', Structure::ACTIVE)
			->count();

	}

	public static function countConsentData(): int {

		return Structure::model()
			->whereConsentData(TRUE)
			->whereStatus(Structure::ACTIVE)
			->whereId('NOT IN', StructureSetting::FIXTURE_STRUCTURES)
			->count();

	}

	/**
	 * Les structures dont les données nourrissent un agrégat : actives, installées et consentantes. Une ferme fermée
	 * décrit une pratique qui n'a plus cours, et une ferme qui n'a pas consenti au partage ne contribue à aucun
	 * agrégat, si bien qu'aucune ligne agrégée n'a à porter ce consentement.
	 */
	public static function getConsenting(): \Collection {

		return Structure::model()
			->select(['id'])
			->whereStatus(Structure::ACTIVE)
			->whereConsentData(TRUE)
			->whereId('IN', self::getInstalledSql())
			->getCollection(index: 'id');

	}

	public static function getByUsers(\Collection $cUser, ?string $type = NULL): \Collection {

		return Structure::model()
			->select(Structure::getSelection())
			->join(Member::model(), 'm1.id = m2.structure')
			->where('m2.user', 'IN', $cUser)
			->where('m1.type', $type, if: ($type !== NULL))
			->where('m1.status', Structure::ACTIVE)
			->sort(new \Sql('FIELD(type, "'.Structure::PRODUCER.'", "'.Structure::SHOP.'", "'.Structure::AMAP.'"), m1.id ASC'))
			->getCollection();

	}

	// `$closed` nomme l'écran fermé qui remplace la page sans l'offre, quand elle a le sien ('bank', 'journal'…) : l'écran de la comptabilité sinon.
	public static function load(\stdClass $data, bool $accounting = FALSE, string $parameterName = 'structure', bool $summary = FALSE, string $closed = 'accounting'): Structure {

		if($data->__page['type'] !== 'remote') {
			\user\ConnectionLib::checkLogged();
		}

		$data->eStructure = \structure\StructureLib::getById(REQUEST($parameterName));

		if($data->__page['type'] === 'remote') {
			$data->eStructure->validate();
		} else {

			$data->eStructure->validate('canRead');

		}

		\structure\StructureLib::connectDatabase($data->eStructure);

		if($data->__page['type'] !== 'remote') {
			MemberLib::visit($data->eStructure);
		}

		self::loadAccounting($data->eStructure);

		if($accounting) {
			self::validateAccounting($data, software: $summary === FALSE, closed: $closed);
		}

		return $data->eStructure;


	}

	/**
	 * L'entrée des cagnottes au menu des ventes, que la structure affiche ou masque dans les réglages
	 * des ventes, absents de la version publique.
	 */
	public static function hasMenuWallet(Structure $eStructure): bool {

		if(StructureSetting::hasCommercialisationApp() === FALSE) {
			return FALSE;
		}

		return $eStructure->conf(Feature::class)['wallet'];

	}

	/**
	 * Les pages de l'espace d'adhérent que le compte connecté ouvre dans l'AMAP, pour ses menus de
	 * groupe (`MenuLib::getAmapGroupMenus()`).
	 */
	public static function getAmapSpace(Structure $eStructure): array {

		if(StructureSetting::hasCommercialisationApp() === FALSE) {
			return [];
		}

		return \amap\CustomerLib::getSpace($eStructure);

	}

	/**
	 * La ferme qui donne accès à chacune de ces AMAP, pour celui qui les administre toutes deux, en
	 * `[identifiant d'AMAP => identifiant de ferme]`.
	 */
	public static function getFarmByAmap(\Collection $cStructureAmap, \Collection $cStructureProducer): array {

		if(StructureSetting::hasCommercialisationApp() === FALSE) {
			return [];
		}

		return \amap\ProducerLib::getFarmByAmap($cStructureAmap, $cStructureProducer);

	}

	/**
	 * Un groupe ou une AMAP n'a jamais de comptabilité, ni ne peut en ouvrir une : arrivé par son adresse sur une page
	 * de comptabilité ou de démarrage (`accounting/company/page/public.p.php`), il retrouve l'accueil où le sélecteur
	 * de structure le mène, avant l'écran fermé et la page de découverte, dont les vues prennent `StructureTemplate`,
	 * qui refuse l'un et l'autre.
	 */
	public static function validateLegal(\stdClass $data): void {

		$data->eStructure->validate('acceptLegal', onFail: fn() => throw new \RedirectAction(StructureUi::getMenuUrl($data->eStructure, NULL) ?? '/'));

	}

	public static function validateAccounting(\stdClass $data, bool $software = TRUE, string $closed = 'accounting'): void {

		self::validateLegal($data);

		if($software) {
			self::validateSoftware($data, $closed);
		}

		if($data->eStructure->hasAccounting() === FALSE) {

			// `canWrite()` dit « est membre » : sur une page qui demande l'offre, `validateSoftware()` refuse un non-membre sans
			// elle, et cette redirection lui dirait que la structure la tient.
			$data->eStructure->validate('canWrite');

			throw new \RedirectAction('/comptabilite/decouvrir?structure='.$data->eStructure['id'], 'replace');

		}

	}

	// Sans l'application, que l'export public n'a pas, la structure ne porte aucun exercice.
	public static function loadAccounting(Structure $eStructure): void {

		$eStructure['cFinancialYear'] = new \Collection();

		if(StructureSetting::hasAccountingApp() === FALSE) {
			return;
		}

		if($eStructure->usesAccounting()) {
			$eStructure['cFinancialYear'] = \financialYear\FinancialYearLib::getAll();
		}

		$eStructure['eFinancialYear'] = \financialYear\FinancialYearLib::loadFinancialYear($eStructure, TRUE);

	}

	/**
	 * Les déclarations de TVA dont la période finit à partir de cette date, rendues par `\vat\DeclarationLib::getFrom()`
	 * avec `blocked` sur celles qui ne pourront plus générer leurs écritures. `$hasVat` est la redevabilité qui
	 * vaudra à partir de la date, NULL quand c'est l'exigibilité qui change.
	 */
	public static function getVatDeclarationsFrom(Structure $eStructure, string $date, ?bool $hasVat): \Collection {

		if(
			StructureSetting::hasAccountingApp() === FALSE or
			$eStructure->hasAccounting() === FALSE
		) {
			return new \Collection();
		}

		return \vat\DeclarationLib::getFrom($eStructure, $date, $hasVat);

	}

	/**
	 * L'exercice qui couvre cette date est-il tenu au livre des recettes.
	 * Toute vente y va au compte de ventes (preaccounting\RatioTransactionLib::getAccountFromItem()) : un compte
	 * posé sur un produit ou un article n'y serait lu par personne.
	 */
	public static function isCashReceipts(Structure $eStructure, string $date): bool {

		if(
			StructureSetting::hasAccountingApp() === FALSE or
			$eStructure->hasAccounting() === FALSE
		) {
			return FALSE;
		}

		self::connectDatabase($eStructure);

		return \financialYear\FinancialYearLib::getFinancialYearForDate($date, new \Collection())->isCashReceipts();

	}

	// Ce que lit la page d'arrivée d'une structure neuve (`StructureUi::getStarted()`) : la communauté qui se promeut au
	// compte connecté (`hasCommunity`, `\main\ForumLib::isPromoted()`), puis, avec commercialisation/, les invitations
	// d'AMAP qui attendent la personne (`cInvite`) et le lien pour en rejoindre une (`amapJoin`), que seuls les
	// observateurs d'interface de l'AMAP lisent : aucun défaut ne les précède.
	public static function loadStart(Structure $eStructure, ?string $inviteKey): void {

		$eStructure['hasCommunity'] = \main\ForumLib::isPromoted(\user\ConnectionLib::getOnline());

		if(StructureSetting::hasCommercialisationApp()) {
			\amap\ProducerLib::fillStart($eStructure, $inviteKey);
		}

	}

	// Ce qui retient une AMAP (`amapServing`), que lisent la ligne de l'équipe d'une AMAP fermée
	// (`StructureAmapUi::getClosedLine()`) et le refus de sa fermeture (`Structure::acceptCloseIdle()`).
	// `$detailed` y ajoute ce que lit le panneau de la fermeture : par producteur, ce qui retient, ou,
	// quand rien ne retient, ce que la fermeture retire (`amap\CloseLib::fillRemoves()`).
	public static function loadClose(Structure $eStructure, bool $detailed = FALSE): void {

		if(StructureSetting::hasCommercialisationApp()) {
			\amap\CloseLib::fillClose($eStructure, $detailed);
		}

	}

	// Faute de navigation, l'API prend toujours l'exercice le plus récent, jamais celui que
	// l'utilisateur a sous les yeux dans le produit.
	public static function loadAccountingApi(Structure $eStructure): void {

		if(StructureSetting::hasAccountingApp() === FALSE) {
			return;
		}

		$eStructure['eFinancialYear'] = $eStructure->usesAccounting()
			? \financialYear\FinancialYearLib::getAll()->first() ?? new \financialYear\FinancialYear()
			: new \financialYear\FinancialYear();

	}

	// R-61 : un geste que l'offre ferme ne s'affiche pas, et la route le refuse quand même pour un écran resté ouvert ou une requête forgée. Le nom sans point porte le message dans le bandeau global.
	public static function validateFeature(Structure $eStructure, string $feature): void {

		if($eStructure->acceptFeature($feature) === FALSE) {
			self::notify('failFeature', $eStructure, $feature);
		}

	}

	public static function getWithoutDatabase(): \Collection {

		$structuresWithDatabase = array_keys(self::getDatabasesWithTable(\securing\Log::model()->getTable()));

		return Structure::model()
			->select(Structure::getSelection())
			->whereId('NOT IN', $structuresWithDatabase, if: $structuresWithDatabase !== [])
			->sort('id')
			->getCollection();

	}

	public static function getDatabasesWithTable(string $table): array {

		$database = Structure::model()->pdo();

		$bases = $database->select('
			SELECT TABLE_SCHEMA FROM information_schema.TABLES
			WHERE TABLE_NAME = '.$database->api->quote($table).'
		')->fetchAll(\PDO::FETCH_COLUMN);

		$basesByStructure = [];

		foreach($bases as $base) {

			// Le préfixe change avec l'environnement (`structure_7` en prod, `dev_structure_7` en dev) :
			// l'identifiant se lit sans lui, et la comparaison à getDatabaseName() écarte les copies
			// à blanc et la démonstration.
			if(preg_match('/structure_([0-9]+)$/', $base, $match) === 0) {
				continue;
			}

			$eStructure = new Structure(['id' => (int)$match[1]]);

			if(StructureSetting::getDatabaseName($eStructure) !== $base) {
				continue;
			}

			$basesByStructure[$eStructure['id']] = $base;

		}

		return $basesByStructure;

	}

	/**
	 * Porte sur une base commune tous les packages rattachés, pour une installation qui lit les rattachements de
	 * la production et vit sur la sienne : la démo (`DemoLib::activate()`) et le bac à sable (main/Lime.s.php).
	 */
	public static function setCommonDatabase(string $database): void {
		\Database::setPackages(array_fill_keys(array_keys(\Database::getPackages()), $database));
	}

	public static function connectDatabase(\structure\Structure $eStructure, bool $migrate = TRUE, bool $isDemo = FALSE): void {

		if(Structure::isConnected($eStructure)) {
			return;
		}

		$base = StructureSetting::getDatabaseName($eStructure, $isDemo);

		foreach(StructureSetting::getPackages() as $package) {
			\Database::setPackage($package, $base);
		}

		\Database::addBase($base, 'ouvretaferme');

		Structure::setConnected($eStructure);

		\ModuleModel::resetDatabases();

		// La version d'une base de structure se tient dans la base commune, qu'un processus à blanc ne
		// doit pas écrire. Une migration jouée ailleurs sur la même structure s'attend : la requête ne
		// touche pas une base à moitié migrée (`MigrateLib::CONNECT_WAIT`).
		if($migrate and OTF_BLANK === FALSE) {
			\data\MigrateLib::live($eStructure, wait: \data\MigrateLib::CONNECT_WAIT);
		}

	}

	/**
	 * Ouvre la base de la structure qui possède des éléments de la base commune.
	 *
	 * Elle se lit à part, avant les éléments, dont la sélection cite des espèces ou des actions qui
	 * ne se lisent que dans cette base. Aucun droit n'est jugé ici, chaque page garde ses éléments
	 * une fois lus, mais seul qui peut lire la structure déclenche sa migration. Des éléments de
	 * structures différentes sont refusés, une requête n'ouvrant qu'une base.
	 *
	 * Aucune structure n'est encore ouverte, et les identifiants viennent de la requête : la lecture ne rend que la
	 * colonne `structure`, et le droit de la page se juge sur ce qu'elle a ouvert.
	 *
	 * Un élément sans structure, comme un e-mail du système, n'en ouvre aucune et se lit comme absent.
	 */
	public static function connectByIds(\ModuleModel $mElement, array $ids): void {

		if(self::connectByIdsIfAny($mElement, $ids) === FALSE) {
			throw new \NotExistsAction($mElement->getModule().' #'.implode(',', $ids));
		}

	}

	/**
	 * Comme `connectByIds()`, pour une page qui sait lire un élément absent : rien n'est ouvert, et elle le dit. Elle
	 * ne passe pas par l'exception de `connectByIds()`, que toute action refusée écrit au journal dès sa construction.
	 */
	public static function connectByIdsIfAny(\ModuleModel $mElement, array $ids): bool {

		$cElement = $mElement
			->select('structure')
			->whereId('IN', $ids)
			->whereStructure('!=', NULL)
			->group('structure')
			->getCollection();

		if($cElement->empty()) {
			return FALSE;
		}

		if($cElement->count() > 1) {
			throw new \NotExpectedAction('Elements of several structures');
		}

		$eStructure = self::getById($cElement->first()['structure']);

		self::connectDatabase($eStructure, migrate: $eStructure->canRead());

		return TRUE;

	}

	public static function disconnectDatabase(array $packages): void {

		// En entier et non package par package : un package absent de la configuration n'a aucune
		// valeur à reprendre, et resterait rattaché à la base de la dernière structure connectée.
		\Database::setPackages($packages);

		Structure::resetConnected();

		\ModuleModel::resetDatabases();

	}

	public static function keepConnection(\Closure $closure): mixed {

		$packages = \Database::getPackages();
		$eUserOnline = \user\ConnectionLib::getOnline();

		// `getConnected()` lève quand aucune structure n'est connectée, et c'est la seule lecture qui
		// existe de cet état.
		try {
			$eStructureConnected = Structure::getConnected();
		} catch(\Exception) {
			$eStructureConnected = new Structure();
		}

		try {
			return $closure();
		} finally {

			\user\ConnectionLib::setOnline($eUserOnline);

			self::disconnectDatabase($packages);

			if($eStructureConnected->notEmpty()) {
				Structure::setConnected($eStructureConnected);
			}

		}

	}

	/**
	 * Appelle `$callback($eStructure)` dans la base de chaque structure de `$cStructure` et rend
	 * `[id de structure => résultat]`, dans l'ordre de la collection, puis rend la connexion de départ.
	 *
	 * Sans migration : un parcours lit des structures qui ne sont pas celle de la page, et une
	 * migration jouée au passage serait une écriture que personne n'a demandée.
	 */
	public static function runByStructures(\Collection $cStructure, \Closure $callback): array {

		return self::keepConnection(function() use($cStructure, $callback) {

			$results = [];

			foreach($cStructure as $eStructure) {

				self::connectDatabase($eStructure, migrate: FALSE);

				$results[$eStructure['id']] = $callback($eStructure);

			}

			return $results;

		});

	}

	/**
	 * Appelle `$closure()` sous la structure `$eStructure`, puis rend la connexion de départ (`keepConnection()`), y
	 * compris aucune structure ouverte.
	 *
	 * C'est la forme d'une tâche qui lit la liste de tout le parc puis traite chaque élément chez sa
	 * structure : une tâche permanente boucle dans un seul processus (`Page::executeCron()`), et l'élément suivant,
	 * comme le tour suivant, ne doit rien lire sous la structure du précédent.
	 *
	 * Avec `$migrate`, la structure s'ouvre comme une page l'ouvre, migration comprise, pour un traitement qui lit sa
	 * base de structure. Sans, elle s'ouvre sans toucher à sa base, pour un traitement qui ne lit que la base commune :
	 * une base en retard ou qu'une migration tient ailleurs n'arrête pas la passe (`MigrateLib::live()`).
	 */
	public static function runInStructure(Structure $eStructure, bool $migrate, \Closure $closure): mixed {

		// La migration lit la version de la structure (`MigrateLib::live()`), que la liste doit donc porter
		if($migrate) {
			$eStructure->expects(['id', 'version']);
		}

		return self::keepConnection(function() use($eStructure, $closure, $migrate) {
			self::connectDatabase($eStructure, migrate: $migrate);
			return $closure();
		});

	}

	public static function runAccounting(\structure\Structure $eStructure, \Closure $closureOk, \Closure $closureKo): mixed {

		if($eStructure->hasAccounting() === FALSE) {
			return $closureKo($eStructure);
		}

		self::connectDatabase($eStructure);
		return $closureOk($eStructure);

	}

	public static function runAccountingAll(\Closure $closure): void {

		if(StructureSetting::hasAccountingApp() === FALSE) {
			return;
		}

		$cStructure = \company\CompanyLib::getAccountingStructures();

		foreach($cStructure as $eStructure) {

			\structure\StructureLib::connectDatabase($eStructure);
			$closure($eStructure);

		}

	}

	/**
	 * Le parcours du parc e-facturation, pendant de runAccountingAll() sur l'autre population.
	 *
	 * Les deux ne se recouvrent pas : l'e-facturation s'active sans la comptabilité et réciproquement.
	 * Une mesure qui porte sur les factures doit donc passer par ici, sous peine de ne voir que les
	 * structures qui ont fait les deux.
	 *
	 * Rend le nombre de structures qu'elle n'a pas pu parcourir, et c'est ce qui la distingue de
	 * runAccountingAll() : l'ouverture de la base est couverte par la garde, pas seulement le corps du
	 * parcours. Un appelant qui pose son propre try/catch autour du seul $closure ne protège rien,
	 * connectDatabase() étant appelé avant lui — une base absente ferait alors tomber la passe entière
	 * dès la première structure manquante, ce qu'un import de production partiel produit couramment en
	 * développement.
	 */
	public static function runPdpAll(\Closure $closure): int {

		$cStructure = \structure\Feature::model()
			->select(['structure' => ['id', 'version']])
			->whereHasPdp(TRUE)
			->getCollection()
			->getColumnCollection('structure');

		$failed = 0;

		foreach($cStructure as $eStructure) {

			try {

				\structure\StructureLib::connectDatabase($eStructure);
				$closure($eStructure);

			} catch(\Exception $e) {
				$failed++;
			}

		}

		return $failed;

	}

	public static function runAll(\Closure $closure): void {

		$cStructure = \structure\Feature::model()
			->select(['structure' => ['id', 'version'], 'hasAccounting'])
			->getCollection()
			->getColumnCollection('structure');

		foreach($cStructure as $eStructure) {

			\structure\StructureLib::connectDatabase($eStructure);
			$closure($eStructure);

		}

	}

	/**
	 * Le Lib qui répond pour ce groupe.
	 *
	 * Pendant de `StructureUi::getClass()` : le type se résout une fois, et un groupe qui enchaîne
	 * autrement écrit une classe plutôt qu'une branche. `StructureCommunityLib` est la classe de
	 * base et le défaut.
	 */
	public static function getCommunityClass(Structure $eStructure): string {

		return match($eStructure['communityType']) {
			Structure::EDUCATION => '\structure\StructureEducationLib',
			default => '\structure\StructureCommunityLib'
		};

	}

	/**
	 * Aligne le dessin du logo par défaut sur ce qui le décide : le type d'un groupe, sinon la première
	 * production active, sinon `none`.
	 *
	 * Tout se relit en base par l'id, dans la transaction de l'appelant : le dessin se décide sur ce
	 * que l'écriture en cours vient de poser, que ni l'élément reçu ni un cache ne peuvent garantir.
	 *
	 * La valeur sort toujours d'une liste fermée, parce qu'elle finit dans un nom de fichier : une
	 * production écrite hors de `build()` avec un nom inconnu rend `none`.
	 */
	public static function synchronizeDefaultLogo(Structure $eStructure): void {

		$eStructure->expects(['id']);

		$eStructureStored = Structure::model()
			->select(['id', 'type', 'communityType', 'defaultLogo'])
			->whereId($eStructure['id'])
			->get();

		$defaultLogo = self::getDefaultLogo($eStructureStored);

		$eStructure['defaultLogo'] = $defaultLogo;

		if($eStructureStored['defaultLogo'] === $defaultLogo) {
			return;
		}

		$eStructureStored['defaultLogo'] = $defaultLogo;

		Structure::model()
			->select(['defaultLogo'])
			->update($eStructureStored);

	}

	/**
	 * Le dessin qu'une structure doit porter, lu en base et sans rien écrire.
	 */
	public static function getDefaultLogo(Structure $eStructure): string {

		$eStructure->expects(['id', 'type', 'communityType']);

		return match($eStructure['type']) {
			Structure::PRODUCER => self::getDefaultLogoByProduction(self::getDefaultLogoProduction($eStructure)),
			Structure::SHOP => Structure::SHOP,
			Structure::AMAP => Structure::AMAP,
			Structure::COMMUNITY => match($eStructure['communityType']) {
				Structure::EDUCATION => Structure::EDUCATION,
				Structure::NETWORK => Structure::NETWORK,
				Structure::ACCOUNTING => Structure::ACCOUNTING,
				// Le schéma admet un groupe sans type de groupe, qui n'a alors aucun dessin à lui.
				NULL => 'none'
			}
		};

	}

	private static function getDefaultLogoProduction(Structure $eStructure): Production {

		return self::applyDefaultLogoProduction(Production::model()->select(['fqn']))
			->whereStructure($eStructure)
			->get();

	}

	/**
	 * Borne une lecture de productions à celle qui donne son dessin à un producteur, la première active.
	 */
	public static function applyDefaultLogoProduction(ProductionModel $mProduction): ProductionModel {

		return $mProduction
			->whereStatus(Production::ACTIVE)
			->sort(['id' => SORT_ASC]);

	}

	/**
	 * Le dessin d'un producteur d'après la production que choisit `applyDefaultLogoProduction()`, ou d'après une
	 * production vide quand il n'en a aucune.
	 */
	public static function getDefaultLogoByProduction(Production $eProduction): string {

		if(
			$eProduction->empty() or
			in_array($eProduction['fqn'], Production::getAll(), TRUE) === FALSE
		) {
			return 'none';
		}

		return $eProduction['fqn'];

	}

	/**
	 * Ce que les autres paquets demandent au formulaire de création d'une structure, construit avant
	 * qu'elle ne s'écrive, dans le même `FailWatch` que ses propres champs : le jour de distribution
	 * d'une AMAP. `createStructure` l'écrit ensuite.
	 */
	public static function buildCreate(Structure $e, array $input): void {

		if(StructureSetting::hasCommercialisationApp()) {
			\amap\ConfigurationLib::buildForStructure($e, $input);
		}

	}

	public static function create(Structure $e, bool $withDefaults = TRUE): void {

		$e->expects(['type']);

		if(
			$e['type'] === Structure::PRODUCER and
			(
				$e->offsetExists('producerType') === FALSE or
				$e['producerType'] === NULL
			)
		) {
			throw new \Exception('A producer is created without producerType');
		}

		// La date dit que la catégorie a été **choisie**, ce que seul l'appelant sait : elle se pose
		// ici pour un choix arrivé par formulaire, et l'appelant qui présume la catégorie au lieu de
		// la demander pose NULL lui-même (`quotation\ContributeLib::createForSignUp()`).
		if(
			$e['type'] === Structure::PRODUCER and
			$e->offsetExists('producerTypeUpdatedAt') === FALSE
		) {
			$e['producerTypeUpdatedAt'] = new \Sql('NOW()');
		}

		// La grille de TVA, que lisent les observateurs de createStructure, se choisit aussi sur le code
		// postal, qu'une création sans adresse ne construit pas.
		if($e->offsetExists('legalPostcode') === FALSE) {
			$e['legalPostcode'] = NULL;
		}

		if($e->isAmap()) {
			$e['verifiedCountry'] = TRUE;
		}

		Structure::model()->beginTransaction();

			Structure::model()->insert($e);

			self::createRows($e, $withDefaults);

		Structure::model()->commit();

		// Create database
		if(OTF_DEMO === FALSE) {
			self::createDatabase($e);
		}

		// Le réglage de la carte, les actions, les espèces et le propriétaire dans l'équipe se posent après la
		// création de la base, et donc hors de la transaction : ils se lisent et s'écrivent dans la base de la structure.
		\map\ConfigurationLib::createForStructure($e);

		if($withDefaults) {
			self::createProduction($e);
		}

		if(isset($e['owner'])) {
			self::createOwnerPresence($e, $e['owner']);
		}

	}

	/**
	 * Les lignes de la base commune que porte une structure neuve, écrites sous elle. Sa base n'existe pas encore
	 * (`createDatabase()`), donc elle s'ouvre sans migration, et aucune ligne d'ici ne s'écrit dans un package de base
	 * de structure, que cette base absente refuserait.
	 */
	private static function createRows(Structure $e, bool $withDefaults): void {

		self::runInStructure($e, migrate: FALSE, closure: function() use($e, $withDefaults) {

			self::synchronizeDefaultLogo($e);

			ConfigurationLib::createForStructure($e);
			\product\ConfigurationLib::createForStructure($e);
			FeatureLib::createForStructure($e);
			SystemLib::createForStructure($e);
			RoleLib::createForStructure($e);
			CommunityLib::createForStructure($e);

			self::notify('createStructure', $e);

			self::createOwner($e);

			if($withDefaults) {
				self::createCommercialisation($e);
			}

		});

	}

	protected static function createProduction(Structure $e): void {

		\work\ActionLib::duplicateForStructure($e);
		\plant\PlantLib::duplicateForStructure($e);

	}

	protected static function createCommercialisation(Structure $e): void {

		\product\UnitLib::duplicateForStructure($e);

		// Le produit des frais de livraison prend son nom et sa TVA dans selling/, absent de la version publique
		if(StructureSetting::hasCommercialisationApp()) {
			\product\ProductLib::createForStructure($e);
		}

	}

	protected static function createOwner(Structure $e): void {

		if(isset($e['owner'])) {

			$eUser = $e['owner'];

			$eMember = new Member([
				'user' => $eUser,
				'structure' => $e,
				'role' => RoleLib::getOne($e, 'admin'),
				'status' => Member::IN,
				'structureStatus' => $e['status']
			]);

			MemberLib::create($eMember);

			\user\TosLib::acceptOnStructure($eUser);

		}

	}

	public static function createOwnerPresence(Structure $e, \user\User $eUser): void {

		if($e->acceptProduction()) {

			$eTeammate = new \hr\Teammate([
				'structure' => $e,
				'user' => $eUser,
				'ePresence' => new \hr\Presence([
					'from' => (\Clock::year() - 1).'-01-01',
					'to' => NULL
				])
			]);

			\hr\TeammateLib::create($eTeammate);

		}

	}

	public static function createDatabase(Structure $e): void {

		Structure::model()->pdo()->exec('CREATE DATABASE IF NOT EXISTS '.StructureSetting::getDatabaseName($e));

		self::connectDatabase($e);

		self::initializeStart();

		self::raiseOwnedIds(StructureSetting::getDatabaseName($e));

		// Les variétés réservées sont celles de toute base, quel que soit le chemin qui la crée : une ferme
		// dupliquée ou une ferme école recopient des tranches qui les citent.
		\plant\VarietyLib::createReserved();

	}

	/**
	 * Les espèces et variétés créées dans cette base prennent leurs ids au-dessus de ceux du référentiel. Plusieurs
	 * lecteurs prennent un même id dans l'une ou l'autre table, sans savoir laquelle le porte.
	 */
	public static function raiseOwnedIds(string $base): void {

		foreach([\plant\Plant::model()->getTable(), \plant\Variety::model()->getTable()] as $table) {
			\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`'.$table.'` AUTO_INCREMENT = '.\reference\PlantLib::ID_FLOOR_OWNED.', ALGORITHM=INPLACE');
		}

	}

	private static function initializeStart(): void {

		foreach(self::getModuleNames() as $class) {

			[$package] = explode('\\', $class);

			if(in_array($package, StructureSetting::getStartPackages())) {
				new \ModuleAdministration($class)->init();
			}

		}

	}

	public static function getModuleNames(): array {

		$modules = [];

		foreach(\Package::getList() as $package => $app) {

			$directory = LIME_DIRECTORY.'/'.$app.'/'.$package.'/module/';

			foreach(glob($directory.'*.m.php') as $path) {
				$modules[] = $package.'\\'.substr($path, strlen($directory), -6);
			}

		}

		return $modules;

	}

	/**
	 * Ce qui se règle depuis la page Profil, et rien d'autre.
	 *
	 * Séparée de getPropertiesUpdate(), qui sert l'écran administratif et l'API : les six champs
	 * y sont déjà pour cinq d'entre eux, mais la liste dit ce qu'un écran écrit, pas ce qu'une
	 * structure porte.
	 */
	public static function getPropertiesProfile(Structure $e, \user\User $eUser): array {

		// ⚠️ Ni `logo` ni `banner` : ils s'écrivent par le téléversement, qui a sa propre action, et
		// n'apparaissent jamais dans le POST de ce formulaire. Les construire ici les remettrait à
		// NULL à chaque enregistrement — `build()` écrit NULL sur une propriété qu'il construit
		// sans la trouver dans l'entrée.
		$properties = ['startedAt', 'url', 'description'];

		// ⚠️ Et `profileVisibility` suit le champ, que le formulaire reçoit de cette même liste : le
		// construire sans le proposer l'écraserait à chaque enregistrement du profil. Ouvrir la fiche
		// à tout le monde, y compris sans compte, revient à qui gère la ferme, comme son logo et son
		// bandeau (décidé le 2026-11-30), et seulement là où la fiche se lit : sous le drapeau des
		// écrans INRAE, ou dans la communauté, qui la sert à tous ses lecteurs.
		if(
			$e->canManageBy($eUser) and
			(\user\UserSetting::isInraeEnabled($eUser) or \main\ForumLib::isOpen($eUser))
		) {
			$properties[] = 'profileVisibility';
		}

		return $properties;

	}

	public static function update(Structure $e, array $properties): void {

		Structure::model()->beginTransaction();

		if(in_array('producerType', $properties)) {
			$e['producerTypeUpdatedAt'] = new \Sql('NOW()');
			$properties[] = 'producerTypeUpdatedAt';
		}

		// Le nom d'avant se relit sous verrou : appelée sous une transaction déjà ouverte (`close()`), une lecture
		// simple rendrait l'instantané de l'appelant et non le nom que l'écriture remplace
		if(
			in_array('name', $properties) and
			StructureSetting::hasCommercialisationApp()
		) {

			$nameBefore = Structure::model()
				->select('name')
				->whereId($e)
				->option('for-update')
				->getValue('name');

			$isRenamed = ($nameBefore !== $e['name']);

		} else {
			$isRenamed = FALSE;
		}

		// L'adresse d'avant se relit sous verrou, pour la même raison que le nom
		if(
			in_array('legalPostcode', $properties) or
			in_array('legalCountry', $properties)
		) {

			$eStructureBefore = Structure::model()
				->select(['id', 'legalCountry', 'legalPostcode'])
				->whereId($e)
				->option('for-update')
				->get();

			// La moitié de l'adresse qui ne s'écrit pas garde sa valeur en base
			$eStructureAfter = new Structure([
				'id' => $e['id'],
				'legalCountry' => in_array('legalCountry', $properties) ? $e['legalCountry'] : $eStructureBefore['legalCountry'],
				'legalPostcode' => in_array('legalPostcode', $properties) ? $e['legalPostcode'] : $eStructureBefore['legalPostcode'],
			]);

			$vatZoneFrom = $eStructureBefore->getVatZone();
			$vatZoneTo = $eStructureAfter->getVatZone();

			$isVatZoneChanged = \product\ProductSetting::isVatZoneChange($vatZoneFrom, $vatZoneTo);

		} else {
			$isVatZoneChanged = FALSE;
		}

		parent::update($e, $properties);

		// Les produits passent sur la grille de la nouvelle zone, sans quoi leur taux ne se lirait plus
		if($isVatZoneChanged) {

			$moves = \product\ProductLib::realignVat($e, $vatZoneFrom, $vatZoneTo);

			CommunityLib::realignLearningVat($e, $vatZoneFrom, $vatZoneTo);

			if(StructureSetting::hasCommercialisationApp()) {
				\selling\ConfigurationLib::realignVatZone($e, $vatZoneFrom, $vatZoneTo);
			}

			$vatZoneChange = \product\ProductSetting::getVatZoneChange($eStructureBefore, $eStructureAfter, $moves);

		}

		// Un nom neuf n'a pas été vu par ceux qui ont examiné la structure sous l'ancien
		if($isRenamed) {
			self::notify('renameStructure', $e);
		}

		// Les ventes proposent le taux de départ du pays une fois celui-ci vérifié par l'utilisateur
		if(
			in_array('verifiedCountry', $properties) and
			$e['verifiedCountry'] and
			StructureSetting::hasCommercialisationApp()
		) {
			\selling\ConfigurationLib::updateProperty($e, 'defaultVat', \product\ProductSetting::getStartVat($e));
		}

		// Le vote du parc sur la nature des articles ne compte que les structures qui partagent leurs données
		if(
			in_array('consentData', $properties) and
			StructureSetting::hasAccountingApp()
		) {
			\company\DictionaryItemLib::synchronizeByStructure($e);
		}

		if(
			in_array('legalCountry', $properties) and
			$e->isCountryVatAllowed() === FALSE
		) {
			ConfigurationLib::updateProperty($e, 'hasVat', FALSE);
		}

		// Une AMAP fermée sert jusqu'au terme de leur contrat les souscriptions déjà signées : son équipe
		// garde l'accès pour distribuer, pointer et encaisser, et seule l'AMAP refuse ce qui est neuf.
		// Son équipe se ferme à sa fin, quand plus rien n'y court (`amap\CloseLib::finish()`).
		if(
			in_array('status', $properties) and
			$e->isAmap() === FALSE
		) {
			MemberLib::synchronizeStructureStatus($e);
		}

		// Sans produit à reparamétrer, un changement qui rend tous les taux inconnus n'a rien à dire, et le bandeau de succès confirme l'adresse
		if(
			$isVatZoneChanged and
			($vatZoneChange['allUnknown'] === FALSE or $vatZoneChange['products'] > 0)
		) {

			// Le taux de départ se lit une fois que la vérification du pays a pu réécrire le taux par défaut
			self::$vatZoneChanges[$e['id']] = [
				'structure' => $e['id'],
				'startVatRate' => \product\ProductSetting::getStartVatRate(\product\ProductLib::getDefaultVat($e), $vatZoneTo),
			] + $vatZoneChange;

		}

		Structure::model()->commit();

		self::depositVatZoneChange($e);

	}

	/**
	 * Le cache et le message attendent l'écriture validée en base : effacé avant, le cache peut se
	 * remplir de nouveau de l'ancienne clé, et le message annoncerait un changement annulé. Tant
	 * qu'une transaction reste ouverte, c'est l'appelant qui l'a ouverte qui dépose, après son commit.
	 */
	private static function depositVatZoneChange(Structure $e): void {

		if(
			Structure::model()->inTransaction() or
			array_key_exists($e['id'], self::$vatZoneChanges) === FALSE
		) {
			return;
		}

		\product\ProductLib::deleteShippingCache($e);
		\session\SessionLib::set(self::VAT_ZONE_CHANGE, self::$vatZoneChanges[$e['id']]);

		unset(self::$vatZoneChanges[$e['id']]);

	}

	/**
	 * Un changement de zone de TVA attend d'être montré : son message dit déjà que l'adresse est
	 * enregistrée, et le bandeau de succès le redirait.
	 */
	public static function hasVatZoneChange(Structure $e): bool {

		return (
			\session\SessionLib::exists(self::VAT_ZONE_CHANGE) and
			\session\SessionLib::get(self::VAT_ZONE_CHANGE)['structure'] === $e['id']
		);

	}

	/**
	 * Le changement de zone de TVA de la structure affichée, que le gabarit montre une fois après
	 * l'enregistrement, quel que soit l'écran rechargé sous le panneau qui l'a fait.
	 */
	public static function pullVatZoneChange(Structure $e): array {

		if(self::hasVatZoneChange($e) === FALSE) {
			return [];
		}

		$vatZoneChange = \session\SessionLib::get(self::VAT_ZONE_CHANGE);
		\session\SessionLib::delete(self::VAT_ZONE_CHANGE);

		return $vatZoneChange;

	}

	/**
	 * Le profil du groupe écrit la structure et son adresse ensemble : un refus tardif de l'adresse
	 * annule aussi le nom. Le profil porte aussi l'organisme certificateur, rangé dans la configuration.
	 */
	public static function updateAdministrative(Structure $e, array $properties, Community $eCommunity, array $propertiesCommunity, Configuration $eConfiguration = new Configuration(), array $propertiesConfiguration = []): void {

		Structure::model()->beginTransaction();

		self::update($e, $properties);

		if($propertiesCommunity !== []) {
			CommunityLib::update($eCommunity, $propertiesCommunity);
		}

		if($propertiesConfiguration !== []) {
			ConfigurationLib::update($eConfiguration, $propertiesConfiguration);
		}

		Structure::model()->commit();

		self::depositVatZoneChange($e);

	}

	public static function updateLegal(Structure $e): void {

		if($e->acceptLegal() === FALSE) {
			throw new \UnsupportedException();
		}

		$e['isLegal'] = TRUE;
		self::update($e, ['isLegal']);

	}

	public static function close(Structure $e): void {

		// Avant la transaction : un observateur y écrit dans la base de la structure, et une connexion ne joue aucune
		// migration dans une transaction, un DDL la validant.
		self::connectDatabase($e);

		// Avant la transaction : les commandes collectives en cours de paiement se dénouent chez Stripe, chacune sous son
		// propre verrou
		if(StructureSetting::hasCommercialisationApp()) {
			\shop\SharedPaymentLib::expireByStructure($e);
		}

		// Ce qui retient une AMAP se relit sous verrou en tête de la transaction, avant toute autre lecture
		// (`amap\CloseLib::lockForClose()`). Un refus valide la transaction, où rien n'est écrit, puis lève : la
		// pile de l'appelant reste à son étage. Le `rollBack()`, qui défait toute la pile (`Module::rollBack()`),
		// est pour une exception, de l'attente d'un verrou à l'écriture d'un observateur.
		Structure::model()->beginTransaction();

			try {

				$idle = (StructureSetting::hasCommercialisationApp() === FALSE or \amap\CloseLib::lockForClose($e));

				if($idle) {

					\structure\StructureLib::update($e, ['status']);

					\api\AccessTokenLib::revokeByReference($e['id']);
					\api\AccessTokenLib::deleteAuthCodeByReference($e['id']);

					self::notify('closeStructure', $e);

				}

			} catch(\Throwable $exception) {
				Structure::model()->rollBack();
				throw $exception;
			}

		Structure::model()->commit();

		if($idle === FALSE) {
			throw new \FailAction('amap\Producer::closeServing');
		}

	}

	public static function delete(Structure $e): void {

		throw new \UnsupportedException();

	}

	/**
	 * `$request` remplace l'appel à l'annuaire dans les tests, comme pour `getTaxReturnIdentity()`.
	 */
	public static function getSiretApi(string $query, ?\Closure $request = NULL): ?array {

		if(Structure::checkSiret($query) === FALSE) {
			return NULL;
		}

		return self::requestCompanyApi($query, $query, $request);

	}

	public static function getSirenApi(string $query, ?\Closure $request = NULL): ?array {

		if(Structure::checkSiren($query) === FALSE) {
			return NULL;
		}

		return self::requestCompanyApi($query, NULL, $request);
	}

	/**
	 * L'identité d'une société dans l'annuaire, telle que la liasse fiscale la transmet (R-105) : l'activité principale
	 * et l'adresse du siège découpée comme le NAD de l'EDI-TDFC la demande. Une valeur non diffusible est rendue vide.
	 * L'annuaire ne rend pas de lieu-dit distinct du complément d'adresse. Rien n'est gardé : l'appelant n'écrit que
	 * ce qui part dans le message.
	 *
	 * L'appel attend moins que celui de la saisie, l'envoi d'une liasse ne devant pas tenir une transaction pendant une
	 * minute. `$request` remplace l'appel dans les tests : `fn(array $params): ?string`, le corps de la réponse ou NULL.
	 *
	 * @return array|null NULL si l'annuaire ne répond pas, ou répond pour une autre société
	 */
	public static function getTaxReturnIdentity(string $siren, ?\Closure $request = NULL): ?array {

		if(Structure::checkSiren($siren) === FALSE) {
			return NULL;
		}

		$request ??= self::getCompanyApiRequest([
			CURLOPT_TIMEOUT => 5,
			CURLOPT_CONNECTTIMEOUT => 5,
		]);

		$read = self::readCompanyApi($siren, NULL, $request);

		if($read === NULL) {
			return NULL;
		}

		[$company, $siege] = $read;

		// La recherche est plein texte : une réponse pour une autre société ne se transmet jamais à sa place
		if(($company['siren'] ?? NULL) !== $siren) {
			return NULL;
		}

		return [
			'naf' => $read['diffused']($siege['activite_principale'] ?? $company['activite_principale'] ?? NULL),
			'number' => $siege['numero_voie'],
			'repetition' => $read['diffused']($siege['indice_repetition'] ?? NULL),
			'type' => $siege['type_voie'],
			'street' => $siege['libelle_voie'],
			'complement' => $siege['complement_adresse'],
			'postcode' => $siege['code_postal'],
			'city' => $siege['libelle_commune'],
			// Le code INSEE de la commune, que la déclaration des honoraires transmet (rejet 313 sans lui)
			'cityCode' => $siege['commune'],
		];

	}

	/**
	 * Le nom officiel d'une entreprise dans l'annuaire, pour préremplir la création d'un tiers depuis un
	 * justificatif. L'appel attend trois secondes au plus, la page de création attendant sa réponse.
	 * `$request` remplace l'appel dans les tests, comme pour `getTaxReturnIdentity()`.
	 *
	 * Le nom d'un entrepreneur individuel (catégorie 1000 de l'INSEE) est celui de la personne. Avec `$brand`, il
	 * se nomme par l'enseigne de son siège quand l'annuaire en diffuse une, comme ses pièces le nomment : la
	 * lecture d'un justificatif fait passer l'enseigne avant le nom d'une personne (décidé le 2026-12-13). Sans
	 * `$brand`, le nom reste le nom légal, que la création d'un tiers pose aussi en raison sociale.
	 *
	 * @return string|null NULL si l'annuaire ne répond pas, ne diffuse pas le nom, ou répond pour une autre société
	 */
	public static function getSirenName(string $siren, ?\Closure $request = NULL, bool $brand = FALSE): ?string {

		if(Structure::checkSiren($siren) === FALSE) {
			return NULL;
		}

		$request ??= self::getCompanyApiRequest([
			CURLOPT_TIMEOUT => 3,
			CURLOPT_CONNECTTIMEOUT => 3,
		]);

		$read = self::readCompanyApi($siren, NULL, $request);

		if($read === NULL) {
			return NULL;
		}

		[$company, $siege] = $read;

		// La recherche est plein texte : une réponse pour une autre société ne nomme jamais ce tiers
		if(($company['siren'] ?? NULL) !== $siren) {
			return NULL;
		}

		$name = $company['nom_raison_sociale'] ?? $company['nom_complet'];

		if($brand and ($company['nature_juridique'] ?? NULL) === '1000') {

			$brandName = $siege['liste_enseignes'][0] ?? $siege['nom_commercial'] ?? NULL;

			if(is_string($brandName)) {
				$name = $read['diffused']($brandName) ?? $name;
			}

		}

		return ($name === NULL) ? NULL : mb_ucwords($name);

	}

	/**
	 * Ce que l'annuaire dit d'une entreprise pour la déclaration des honoraires (DAS-2), qui sépare la personne physique
	 * de la personne morale : `natural` vaut TRUE pour un entrepreneur individuel (catégorie juridique 1000 de l'INSEE),
	 * FALSE pour toute autre catégorie, et NULL quand l'annuaire n'en rend aucune. Pour une personne physique, le nom et
	 * les prénoms sont ceux du dirigeant personne physique : l'annuaire écrit le nom d'usage entre parenthèses après le
	 * nom de famille (« DUPONT (MARTIN) », ou le même nom répété), seul le nom de famille est gardé. Le nom et les
	 * prénoms sont rendus dans la casse de l'annuaire : une mise en forme abîmerait « O'NEILL » ou « DE LA FONTAINE »
	 * sur une déclaration fiscale. Une valeur non diffusible, ou protégée à la demande du dirigeant (`[PROTÉGÉ]`), est
	 * rendue vide. Une entreprise à diffusion partielle est rendue avec sa catégorie quand l'annuaire la diffuse, sans
	 * nom ni prénoms, et un statut de diffusion absent vaut diffusion partielle. Rien n'est gardé ici.
	 *
	 * L'appel attend trois secondes au plus, comme `getSirenName()`. `$request` remplace l'appel dans les tests.
	 *
	 * @return array|null `['natural' => ?bool, 'lastName' => ?string, 'firstNames' => ?string]`, NULL si l'annuaire ne
	 * répond pas, ou répond pour une autre entreprise
	 */
	public static function getPersonIdentity(string $siren, ?\Closure $request = NULL): ?array {

		if(Structure::checkSiren($siren) === FALSE) {
			return NULL;
		}

		$request ??= self::getCompanyApiRequest([
			CURLOPT_TIMEOUT => 3,
			CURLOPT_CONNECTTIMEOUT => 3,
		]);

		$read = self::readCompanyApi($siren, NULL, $request);

		if($read === NULL) {
			return NULL;
		}

		[$company] = $read;

		// La recherche est plein texte : une réponse pour une autre entreprise ne décrit jamais ce tiers
		if(($company['siren'] ?? NULL) !== $siren) {
			return NULL;
		}

		$identity = [
			'natural' => NULL,
			'lastName' => NULL,
			'firstNames' => NULL,
		];

		// Une diffusion partielle (`statut_diffusion` autre que `O`) est demandée par l'entreprise elle-même, pour un
		// entrepreneur individuel par la personne : sa catégorie, que l'annuaire diffuse encore, est reprise, jamais son
		// nom. Un statut absent se lit comme partiel : un nom laissé vide se complète, un nom repris contre le choix de
		// la personne ne se retire plus de la déclaration où il est parti
		$partial = (($company['statut_diffusion'] ?? NULL) !== 'O');

		// Une valeur qui n'est pas une chaîne se lit comme absente : passée au filtre des valeurs non diffusibles, elle
		// lèverait une \TypeError après l'écriture du tiers, que la page de création ne rattrape pas
		$diffused = function(mixed $value) use($read): ?string {

			if(is_string($value) === FALSE) {
				return NULL;
			}

			$value = $read['diffused']($value);

			if($value === NULL or mb_strtoupper(trim($value)) === '[PROTÉGÉ]' or trim($value) === '') {
				return NULL;
			}

			return trim($value);

		};

		$category = $diffused($company['nature_juridique'] ?? NULL);

		// L'INSEE regroupe sous 1000 depuis le 01/07/2018 les catégories 1100 à 1900 des personnes physiques, dont 1600
		// « Exploitant agricole » : une catégorie de cette famille qu'un établissement ancien porterait encore se lit de même
		$identity['natural'] = ($category === NULL) ? NULL : str_starts_with($category, '1');

		if($identity['natural'] !== TRUE or $partial) {
			return $identity;
		}

		foreach($company['dirigeants'] ?? [] as $manager) {

			if(($manager['type_dirigeant'] ?? NULL) !== 'personne physique') {
				continue;
			}

			$lastName = $diffused($manager['nom'] ?? NULL);

			if($lastName !== NULL) {
				$lastName = trim(preg_replace('/\s*\(.*\)$/u', '', $lastName));
			}

			$firstNames = $diffused($manager['prenoms'] ?? NULL);

			$identity['lastName'] = ($lastName === '') ? NULL : $lastName;
			$identity['firstNames'] = $firstNames;

			break;

		}

		return $identity;

	}

	/**
	 * L'appel à l'annuaire, `fn(array $params): ?string`, qui rend le corps d'une réponse 200, sinon NULL.
	 *
	 * Une réponse 429 dit que l'annuaire refuse le débit de l'adresse appelante. `$retries` la redemande autant de fois,
	 * après une pause d'une seconde de plus à chaque essai, pour une série d'appels (le script de reprise, l'annuaire
	 * interrogé à l'enregistrement des tiers, `\thirdParty\ThirdPartyLib::updateFromDirectoryAfterCommit()`) ; les
	 * autres appels n'ont qu'un essai, leur réponse remplissant un champ que l'utilisateur attend. `$interval`, en microsecondes, espace
	 * l'envoi du précédent envoi du processus qui l'a demandé, pour rester sous le débit admis.
	 *
	 * Sous le lanceur de tests, rien ne part et l'annuaire est muet : un test pose sa réponse par le `$request` de
	 * l'appelant.
	 */
	public static function getCompanyApiRequest(array $options = [], int $retries = 0, int $interval = 0): \Closure {

		return function(array $params) use($options, $retries, $interval): ?string {

			if(\dev\TestLib::$running !== NULL) {
				return NULL;
			}

			if($interval > 0) {

				$wait = self::$companyApiLast + $interval / 1000000 - microtime(TRUE);

				if($wait > 0) {
					usleep((int)($wait * 1000000));
				}

				self::$companyApiLast = microtime(TRUE);

			}

			return self::sendCompanyApi(function() use($params, $options): ?array {

				$curl = new \util\CurlLib();

				try {
					$values = $curl->exec('https://recherche-entreprises.api.gouv.fr/search', $params, 'GET', $options);
				} catch(\Exception) {
					return NULL;
				}

				return [$curl->getLastInfos()['httpCode'], $values];

			}, $retries, sleep(...));

		};

	}

	/**
	 * Un envoi à l'annuaire, `$send` rendant `[code HTTP, corps]` ou NULL quand rien n'a pu partir, redemandé sur une
	 * réponse 429 jusqu'à `$retries` fois après `$wait(1)`, `$wait(2)`… secondes. Rend le corps d'une réponse 200, sinon NULL.
	 * Séparé de l'appel lui-même pour que la reprise sur 429 s'éprouve sans réseau.
	 */
	public static function sendCompanyApi(\Closure $send, int $retries, \Closure $wait): ?string {

		for($try = 0; ; $try++) {

			$response = $send();

			if($response === NULL) {
				return NULL;
			}

			[$httpCode, $values] = $response;

			if($httpCode === 429 and $try < $retries) {
				$wait($try + 1);
				continue;
			}

			return ($httpCode === 200) ? $values : NULL;

		}

	}

	/**
	 * La réponse de l'annuaire lue et filtrée : la société, son siège ou l'établissement demandé, le SIRET retenu, et le
	 * filtre des valeurs non diffusibles.
	 *
	 * @return array|null `[$company, $siege, 'siret' => ?string, 'diffused' => \Closure]`
	 */
	private static function readCompanyApi(string $query, ?string $siret, \Closure $request): ?array {

		$values = $request([
			'q' => $query,
			'page' => 1,
			'per_page' => 1
		]);

		if($values === NULL) {
			return NULL;
		}

		// Un 200 qui n'est pas la réponse attendue (page d'erreur d'un intermédiaire, corps vide, message de quota) vaut
		// une absence de réponse, comme un autre code
		$data = json_decode($values, TRUE);

		if(is_array($data) === FALSE or is_array($data['results'] ?? NULL) === FALSE) {
			return NULL;
		}

		$data = $data['results'];

		if($data === []) {
			return NULL;
		}

		$company = $data[0];

		if(empty($company['nom_raison_sociale']) and empty($company['nom_complet'])) {
			return NULL;
		}

		$siege = $company['siege'] ?? [];

		if($siret !== NULL and (($company['matching_etablissements'][0]['siret'] ?? NULL) !== $siret)) {
			return NULL;
		}

		$diffused = function(?string $value): ?string {
			if($value !== NULL and in_array(mb_strtoupper($value), ['[NON-DIFFUSIBLE]', '[ND]'], TRUE)) {
				return NULL;
			}
			return $value;
		};

		$company['nom_raison_sociale'] = $diffused($company['nom_raison_sociale'] ?? NULL);
		$company['nom_complet'] = $diffused($company['nom_complet'] ?? NULL);

		foreach(['libelle_commune', 'commune', 'code_postal', 'numero_voie', 'type_voie', 'libelle_voie', 'complement_adresse'] as $field) {
			$siege[$field] = $diffused($siege[$field] ?? NULL);
		}

		if($siret !== NULL and ($siege['siret'] ?? NULL) !== $siret) {

			$etablissement = $company['matching_etablissements'][0];

			foreach(['adresse', 'code_postal', 'libelle_commune', 'commune'] as $field) {
				$etablissement[$field] = $diffused($etablissement[$field] ?? NULL);
			}

			$siege = [
				'siret' => $siret,
				'libelle_commune' => $etablissement['libelle_commune'],
				'commune' => $etablissement['commune'],
				'code_postal' => $etablissement['code_postal'],
				'numero_voie' => NULL,
				'type_voie' => NULL,
				'libelle_voie' => NULL,
				'complement_adresse' => NULL,
			];

			if($etablissement['adresse'] !== NULL and $etablissement['code_postal'] !== NULL and $etablissement['libelle_commune'] !== NULL) {

				$suffix = ' '.$etablissement['code_postal'].' '.$etablissement['libelle_commune'];

				if(str_ends_with($etablissement['adresse'], $suffix)) {
					$siege['libelle_voie'] = substr($etablissement['adresse'], 0, -strlen($suffix));
				}

			}

		} else if($siret === NULL and ($company['nombre_etablissements_ouverts'] ?? 0) === 1) {

			$siret = $siege['siret'] ?? NULL;

		}

		return [$company, $siege, 'siret' => $siret, 'diffused' => $diffused];

	}

	// $siret posé (voie getSiretApi, valeur déjà épurée par checkSiret) : l'établissement rendu
	// est celui demandé, jamais déduit du siège — la recherche par SIRET est exacte, ou rien.
	private static function requestCompanyApi(string $query, ?string $siret, ?\Closure $request): ?array {

		$read = self::readCompanyApi($query, $siret, $request ?? self::getCompanyApiRequest());

		if($read === NULL) {
			return NULL;
		}

		[$company, $siege] = $read;
		$siret = $read['siret'];

		if($company['nom_raison_sociale'] !== NULL) {
			$legalName = mb_ucwords($company['nom_raison_sociale']);
		} else if($company['nom_complet'] !== NULL) {
			$legalName = mb_ucwords($company['nom_complet']);
		} else {
			$legalName = NULL;
		}

		$legalStreet1 = mb_ucwords(trim((($siege['numero_voie'] ?? NULL) ? $siege['numero_voie'].' ' : '').(($siege['type_voie'] ?? NULL) ? $siege['type_voie'].' ' : '').($siege['libelle_voie'] ?? '')));

		if($legalStreet1 === '') {
			$legalStreet1 = NULL;
		}

		return [
			'siren' => $company['siren'],
			'siret' => $siret,
			'legalName' => $legalName,
			'legalCity' => ($siege['libelle_commune'] ?? NULL) ? mb_ucwords($siege['libelle_commune']) : '',
			'legalPostcode' => $siege['code_postal'] ?? NULL,
			'legalStreet1' => $legalStreet1,
			'legalStreet2' => ($siege['complement_adresse'] ?? NULL) ? mb_ucwords($siege['complement_adresse']) : NULL,
			'isOrganic' => $company['complements']['est_bio'] ?? FALSE,
			'legalCategory' => self::matchLegalCategory($company['nature_juridique'] ?? NULL)
		];

	}

	public static function matchLegalCategory(?string $natureJuridique): ?int {

		if($natureJuridique === NULL or preg_match('/^[0-9]{4}$/', $natureJuridique) !== 1) {
			return NULL;
		}

		$category = (int)$natureJuridique;

		if(in_array($category, StructureSetting::CATEGORIES_JURIDIQUES, TRUE)) {
			return $category;
		}

		return StructureSetting::CATEGORIES_JURIDIQUES_FAMILLES[intdiv($category, 100)] ?? StructureSetting::CATEGORIE_JURIDIQUE_AUTRE;

	}

	/**
	 * L'AMAP s'ouvre par un drapeau que seul son package lit. Un compte ne crée une AMAP que là où une structure se
	 * crée sur place : le bac à sable ouvre le drapeau aux membres d'une structure de test pour la documentation, et
	 * chaque AMAP qu'il porte doit rester celle d'un essai.
	 */
	public static function isAmapEnabled(\user\User $eUser): bool {

		if(StructureSetting::hasCommercialisationApp() === FALSE) {
			return FALSE;
		}

		return (StructureSetting::$createOpen and \amap\AmapSetting::isEnabled($eUser));

	}

	// Les régions de comparaison sont celles de la mercuriale des réseaux, qui en tient la liste.
	public static function acceptQuotationRegion(string $region): bool {

		if(StructureSetting::hasCommercialisationApp() === FALSE) {
			return FALSE;
		}

		return array_key_exists($region, \quotation\QuotationSetting::getRegions());

	}

	// Les référents et les fonctionnalités d'une AMAP se lisent dans son package.
	public static function isAmapReferent(Structure $eStructure): bool {

		if(StructureSetting::hasCommercialisationApp() === FALSE) {
			return FALSE;
		}

		return \amap\ReferentLib::isReferent($eStructure);

	}

	// Pose sur chaque membre les producteurs qu'il tient dans l'AMAP, et dit si l'un d'eux en tient un.
	public static function loadAmapMemberProducers(Structure $eStructure, \Collection $ccMember): bool {

		if(
			StructureSetting::hasCommercialisationApp() === FALSE or
			$eStructure->isAmap() === FALSE
		) {
			return FALSE;
		}

		return \amap\ProducerLib::fillMembers($eStructure, $ccMember);

	}

	/**
	 * Les trois nombres que « Le bureau » montre sous sa liste, `referents` pour les personnes qui suivent un
	 * producteur actif, `followed` pour les producteurs actifs suivis et `orphans` pour ceux qui n'ont aucun référent.
	 * Vide hors d'une AMAP et sans producteur actif.
	 */
	public static function getAmapReferentCounts(Structure $eStructure): array {

		if(
			StructureSetting::hasCommercialisationApp() === FALSE or
			$eStructure->isAmap() === FALSE
		) {
			return [];
		}

		return \amap\ReferentLib::countByAmap($eStructure);

	}

	public static function hasAmapFeature(Structure $eStructure, string $feature): bool {

		if(
			StructureSetting::hasCommercialisationApp() === FALSE or
			$eStructure->isAmap() === FALSE
		) {
			return FALSE;
		}

		return $eStructure->conf(\amap\Configuration::class)->hasFeature($feature);

	}

	/**
	 * Une ferme école se lit par tout compte connecté. Un hôte qui ne sert pas les fermes la ferme ; ses
	 * observateurs appartiennent au code de la commercialisation, que l'export public retire.
	 */
	public static function canSchool(Structure $eStructure): bool {

		if(
			\user\ConnectionLib::isLogged() === FALSE or
			$eStructure->isSchool() === FALSE
		) {
			return FALSE;
		}

		if(StructureSetting::hasCommercialisationApp() === FALSE) {
			return TRUE;
		}

		return (in_array(FALSE, self::notify('canSchool', $eStructure), TRUE) === FALSE);

	}

	// L'offre logiciel d'une structure se juge dans le package des abonnements. Sans lui, tout est ouvert,
	// et les plafonds d'e-mails sont ceux de l'offre la plus haute.
	public static function acceptSoftware(Structure $eStructure, string $software): bool {

		if(StructureSetting::hasSubscriptionPackage() === FALSE) {
			return TRUE;
		}

		return self::notify('acceptSoftware', $eStructure, $software)[0];

	}

	public static function acceptFeature(Structure $eStructure, string $feature): bool {

		// L'API reste gratuite pour un groupe (16/10/2026), sans offre logiciel à juger, et le connecteur MCP suit sa
		// porte (décidé le 2026-12-11).
		if(
			in_array($feature, [Structure::FEATURE_API, Structure::FEATURE_MCP], TRUE) and
			$eStructure->isApiPaid() === FALSE
		) {
			return TRUE;
		}

		if(StructureSetting::hasSubscriptionPackage() === FALSE) {
			return TRUE;
		}

		return self::notify('acceptFeature', $eStructure, $feature)[0];

	}

	/**
	 * L'offre tenue ce jour ouvre-t-elle la fonctionnalité ? À l'inverse d'acceptFeature(), qui dit si une porte
	 * est levée et la lève pour tout le monde tant qu'aucune date n'est fixée, la réponse s'évalue à la date du
	 * jour quand la dev n'en simule aucune : elle ouvre ce qui reste fermé sans elle, au lieu de fermer ce qui est
	 * ouvert.
	 * Sans le package des abonnements, aucune offre ne se tient.
	 */
	public static function hasFeature(Structure $eStructure, string $feature): bool {

		if(StructureSetting::hasSubscriptionPackage() === FALSE) {
			return FALSE;
		}

		return self::notify('hasFeature', $eStructure, $feature)[0];

	}

	/**
	 * Une période payée de l'offre qui ouvre la fonctionnalité couvre-t-elle `$date` ? Ni l'essai, ni la gratuité, ni
	 * l'offre de l'équipe n'y comptent, et c'est la date de l'appelant qui joue, et non celle de l'horloge. Sans le
	 * package des abonnements, rien n'est payé.
	 */
	public static function hasPaidFeature(Structure $eStructure, string $feature, string $date): bool {

		if(StructureSetting::hasSubscriptionPackage() === FALSE) {
			return FALSE;
		}

		return self::notify('hasPaidFeature', $eStructure, $feature, $date)[0];

	}

	/**
	 * Une ligne d'abonnement à l'offre qui ouvre la fonctionnalité, ou à une offre au-dessus, couvre-t-elle le jour des
	 * portes ? Payée ou offerte par l'équipe, mais jamais la gratuité de toutes les structures, ni un essai hors des
	 * fonctionnalités des formations qui le comptent (`Subscription::TRIAL_SUBSCRIBED`). Sans le package des
	 * abonnements, aucune ligne ne se tient.
	 */
	public static function hasSubscribedFeature(Structure $eStructure, string $feature): bool {

		if(StructureSetting::hasSubscriptionPackage() === FALSE) {
			return FALSE;
		}

		return self::notify('hasSubscribedFeature', $eStructure, $feature)[0];

	}

	/**
	 * Parmi `$cStructure`, les structures qui tiennent la fonctionnalité au sens de `hasSubscribedFeature()`, lues en
	 * une requête et sans mémoire, quel que soit leur nombre : la file qui juge beaucoup de comptes à la fois, ou la page
	 * qui juge toutes les structures d'un compte. Sans le package des abonnements, aucune.
	 *
	 * @return int[]
	 */
	public static function getSubscribedFeatureIds(\Collection $cStructure, string $feature): array {

		if(StructureSetting::hasSubscriptionPackage() === FALSE) {
			return [];
		}

		return self::notify('getSubscribedFeatureIds', $cStructure, $feature)[0];

	}

	/**
	 * L'offre à montrer là où la fonctionnalité est refusée : `software`, l'offre la plus basse qui l'ouvre, et `seed`,
	 * son prix public, ou un `software` NULL sans `seed` tant qu'aucune offre ne se prend, où l'écran dit sa réserve.
	 * Le code ouvert la transporte jusqu'à
	 * `StructureUi::getObserverEntries('getFeatureLockEntries')`, et n'en lit que la présence de `software`, pour
	 * savoir si les offres se prennent déjà (`dashboard\DashboardLib::getLockOffer()` et `isOpening()`). Vide sans le package des abonnements : l'écran garde
	 * alors son refus. Un écran qui chiffre les offres (`$withOffers`) les reçoit même avant leur ouverture, pour ne
	 * montrer qu'une seule carte quelle que soit la date (décidé le 2026-11-15). Un écran qui propose l'essai le demande
	 * par `$withTrial`, et reçoit `trialAvailable`, FALSE sans la demande.
	 *
	 * @return array{software?: ?string, seed?: array}
	 */
	public static function getFeatureOffer(Structure $eStructure, string $feature, bool $withOffers = FALSE, bool $withTrial = FALSE): array {

		if(StructureSetting::hasSubscriptionPackage() === FALSE) {
			return [];
		}

		return self::notify('getFeatureOffer', $eStructure, $feature, $withOffers, $withTrial)[0];

	}

	/**
	 * L'offre que la structure tient d'elle-même, sans la gratuité de toutes les structures, ouvre-t-elle la
	 * fonctionnalité ? Sans le package des abonnements, aucune offre ne se nomme : la réponse ouvre tout.
	 */
	public static function holdsFeatureOffer(Structure $eStructure, string $feature): bool {

		if(StructureSetting::hasSubscriptionPackage() === FALSE) {
			return TRUE;
		}

		return self::notify('holdsFeatureOffer', $eStructure, $feature)[0];

	}

	/**
	 * La fin des lignes d'abonnement qui ouvrent la fonctionnalité : `endDate` et `ended`, ou rien quand aucune fin
	 * n'est à dire (sans le package des abonnements, fonctionnalité ouverte autrement, offre finie depuis longtemps).
	 *
	 * @return array{endDate?: string, ended?: bool}
	 */
	public static function getFeatureEnd(Structure $eStructure, string $feature): array {

		if(StructureSetting::hasSubscriptionPackage() === FALSE) {
			return [];
		}

		return self::notify('getFeatureEnd', $eStructure, $feature)[0];

	}

	// L'écran fermé qui remplace la page porte l'offre à prendre, `$closed` dit ce qu'elle ouvre ('accounting', 'api').
	public static function validateSoftware(\stdClass $data, string $closed): void {

		if(StructureSetting::hasSubscriptionPackage() === FALSE) {
			return;
		}

		self::notify('validateSoftware', $data, $closed);

	}

	/**
	 * Ce que l'écran fermé `$closed` sait de l'offre à prendre, pour un écran qui reste ouvert en partie et pose
	 * l'affiche de l'offre au-dessus de ce qu'il garde. Sans le package des abonnements, rien ne se ferme : vide.
	 */
	public static function getClosedPage(Structure $eStructure, string $closed): array {

		if(StructureSetting::hasSubscriptionPackage() === FALSE) {
			return [];
		}

		return self::notify('getClosedPage', $eStructure, $closed)[0];

	}

	/**
	 * Ce qu'un écran d'administration montre à côté du nom de chaque structure (StructureUi::getAdminName()), posé
	 * sur les structures avant leur affichage. Sans le package des abonnements, rien n'est posé et le nom reste seul.
	 */
	public static function fillAdminNames(\Collection $cStructure): void {

		if(StructureSetting::hasSubscriptionPackage() === FALSE) {
			return;
		}

		self::notify('fillAdminNames', $cStructure);

	}

	/**
	 * L'abonnement que la fermeture fait perdre à la structure, posé sur elle pour l'écran qui la ferme
	 * (StructureUi::getCloseButtons() pour une ferme, StructureCommunityUi::breakClose() pour un groupe). Sans le package des abonnements, rien n'est posé et l'écran ne dit rien.
	 */
	public static function fillLostOffer(Structure $eStructure): void {

		if(StructureSetting::hasSubscriptionPackage() === FALSE) {
			return;
		}

		self::notify('fillLostOffer', $eStructure);

	}

	/**
	 * L'offre que la structure tient aujourd'hui et le dernier jour de son essai, NULL hors essai, pour la page qui ouvre
	 * le module de gestion. Sans le package des abonnements, ni offre ni essai.
	 *
	 * @return array{software: ?string, trialEnd: ?string}
	 */
	public static function getStartOffer(Structure $eStructure): array {

		if(StructureSetting::hasSubscriptionPackage() === FALSE) {
			return ['software' => NULL, 'trialEnd' => NULL];
		}

		return self::notify('getStartOffer', $eStructure)[0];

	}

	/**
	 * Les offres dont la limite de campagnes dépasse `$limit`, de la plus basse à la plus haute, avec leurs deux
	 * limites. Sans le package des abonnements, aucune.
	 *
	 * @return array<string, array{campaign: int, contact: int}>
	 */
	public static function getCampaignLimitOffers(Structure $eStructure, int $limit): array {

		if(StructureSetting::hasSubscriptionPackage() === FALSE) {
			return [];
		}

		return self::notify('getCampaignLimitOffers', $eStructure, $limit)[0];

	}

	/**
	 * Le plafond d'appels à l'API par jour que l'offre de la structure lui ouvre, NULL quand aucune offre ne le règle :
	 * l'API applique alors son plafond par défaut, jamais aucun plafond.
	 */
	public static function getApiDayLimit(Structure $eStructure): ?int {

		if(StructureSetting::hasSubscriptionPackage() === FALSE) {
			return NULL;
		}

		return self::notify('getApiDayLimit', $eStructure)[0];

	}

	public static function getCampaignLimit(Structure $eStructure): int {

		if(StructureSetting::hasSubscriptionPackage() === FALSE) {
			return Structure::getCampaignExpertLimit();
		}

		return self::notify('getCampaignLimit', $eStructure)[0];

	}

	public static function getContactLimit(Structure $eStructure): int {

		if(StructureSetting::hasSubscriptionPackage() === FALSE) {
			return Structure::getContactMemberLimit();
		}

		return self::notify('getContactLimit', $eStructure)[0];

	}

	/**
	 * Les réglages que la vente ajoute à l'écran des e-mails de la structure, validés avant toute écriture :
	 * chacun rend l'écriture à jouer, que `ConfigurationLib::updateEmail()` place dans la transaction de la
	 * signature.
	 */
	public static function buildEmail(Structure $eStructure, array $input): array {

		if(StructureSetting::hasCommercialisationApp() === FALSE) {
			return [];
		}

		return [\selling\ConfigurationLib::buildEmail($eStructure, $input)];

	}

	/**
	 * Ce que le code fermé ajoute aux informations légales selon l'écran d'où l'on vient (`$origin`) : un
	 * champ ne s'y demande que là où il est nécessaire. Les valeurs proposées sont lues ici, l'écran
	 * (`StructureUi::getLegalForm()`) ne va pas les chercher.
	 */
	public static function getLegalDefaults(Structure $eStructure, ?string $origin): array {

		if($origin === NULL or StructureSetting::hasSubscriptionPackage() === FALSE) {
			return [];
		}

		return array_merge(...self::notify('getLegalDefaults', $eStructure, $origin));

	}

	/**
	 * Les champs du code fermé, validés avant toute écriture comme ceux de la structure : chaque
	 * observateur rend l'écriture à jouer, que `updateLegalInformation()` place dans la transaction des
	 * informations légales. Sans `$origin`, aucun champ ne s'est affiché, donc aucun ne s'écrit.
	 */
	public static function buildLegal(Structure $eStructure, ?string $origin, array $input): array {

		if($origin === NULL or StructureSetting::hasSubscriptionPackage() === FALSE) {
			return [];
		}

		return self::notify('buildLegal', $eStructure, $origin, $input);

	}

	public static function updateLegalInformation(Structure $e, array $properties, array $writes): void {

		Structure::model()->beginTransaction();

			self::update($e, $properties);

			foreach($writes as $write) {
				$write();
			}

		Structure::model()->commit();

		self::depositVatZoneChange($e);

	}

	/**
	 * Les réseaux et groupes de formation actifs que le compte ouvre par `MemberLib::getVisitor()` sans en être membre,
	 * rangés par nature puis par nom. L'adhésion qui compte est la ligne en base : celle que la visite prête n'en a pas,
	 * ou n'est que la copie d'une ligne que la requête lit déjà.
	 */
	public static function getVisitableByUser(\user\User $eUser): \Collection {

		return self::applyVisitableByUser($eUser)
			->select(Structure::getSelection())
			->sort(['name' => SORT_ASC])
			->getCollection(NULL, NULL, ['communityType', 'id']);

	}

	public static function countVisitableByUser(\user\User $eUser): int {
		return self::applyVisitableByUser($eUser)->count();
	}

	private static function applyVisitableByUser(\user\User $eUser): StructureModel {

		return Structure::model()
			->whereType(Structure::COMMUNITY)
			->whereCommunityType('IN', [Structure::NETWORK, Structure::EDUCATION])
			->whereStatus(Structure::ACTIVE)
			->whereId('NOT IN', StructureSetting::FIXTURE_STRUCTURES)
			->where('NOT '.Member::model()
				->whereUser($eUser)
				->whereStatus(Member::IN)
				->whereStructure(new \Sql('m1.id'))
				->existsSql());

	}

}
