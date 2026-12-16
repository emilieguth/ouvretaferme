<?php
namespace structure;

require_once __DIR__.'/AttackBenchFixture.php';
require_once __DIR__.'/AttackBenchSecondFixture.php';

/**
 * Le banc d'attaque de `structure` (`AttackBenchFixture`, qui dit ce que le banc joue et juge) : les routes de la
 * structure elle-même, ferme ou groupe, d'une adhésion, d'un rôle, du système, de la configuration, des
 * fonctionnalités, des invitations, des ateliers et de l'enquête d'une ferme, de ses clés d'API et de ses abonnements,
 * de ses réglages, de sa fiche et du sélecteur, et les gestes d'un groupe et de ses sous-groupes, contre ceux de F1 joués
 * par l'administrateur de F2.
 *
 * Lancement : dev/test package=structure file=AttackBench
 */
class AttackBenchTest extends \dev\TransactionTest {

	use AttackBenchFixture;
	use AttackBenchSecondFixture;

	const PAGES = ['base/structure/page'];

	/**
	 * `structure:doCreate` reste non jugée, et le restera : une structure se crée sans parent, sur le compte connecté
	 * seul, donc ni `getCreateRoutes()` ni `EXCEPTIONS` ne la prennent, comme `betaAmap:doCreate`.
	 */
	const MODULES = [
		Member::class,
		Role::class,
		System::class,
		Configuration::class,
		Feature::class,
		Invite::class,
		Production::class,
		Survey::class,
		Structure::class,
		Section::class,
	];

	const UNCOVERED = [
		BetaAmap::class => 'la candidature à l\'AMAP du compte connecté, bâtie sur lui seul (getCreateElement()) : ni élément ni parent qu\'une autre structure désigne, et B qui candidate pour lui-même ne touche rien de A ; une création n\'entre dans EXCEPTIONS que rejouée par getCreateRoutes(), qui demande un parent',
		ProducerSurvey::class => 'le questionnaire du compte connecté, rendu par getElement() sans lire l\'identifiant posté : ses deux routes sont dans EXCEPTIONS',
	];

	/**
	 * Le rôle d'une adhésion se change sur celle d'un autre membre : l'administrateur ne change pas le sien
	 * (`canUpdateRole`). La période du récapitulatif ne se règle que sur une ferme qui tient la RH (`acceptUpdatePeriod()`).
	 *
	 * Les écrans d'un groupe se lisent sur G2, dont le témoin devient administrateur, et non sur G3, dont B est membre. La
	 * météo se lit sur A1, où le témoin entre de même, posée en un lieu : B lit F1 par G3, et `canRead` lui en ouvre la
	 * météo. Seule une AMAP se ferme par le panneau. Le pays ne se change que sur une structure dont il n'est pas encore
	 * vérifié, A1 posée dans cet état, et les données légales ne s'ouvrent que sur une structure qui ne les a pas. La
	 * fermeture se joue sur G2, dont les écrans passent avant elle : jouée sur F1, elle en sortirait le témoin pour les
	 * routes suivantes de la transaction.
	 */
	const ELEMENTS = [
		'structure/member:doUpdate' => 'memberOther',
		'structure/member:update' => 'memberOther',
		'structure/configuration:updatePeriod' => 'configurationHr',
		'structure/configuration:doUpdatePeriod' => 'configurationHr',
		'structure/community:/groupe/{id}' => 'structureCommunity',
		'structure/community:/groupe/{id}/section/{section@int}' => 'structureCommunity',
		'structure/community:/groupe/{id}/fermes/ecole' => 'structureCommunity',
		'structure/community:/groupe/{id}/mes-fermes' => 'structureCommunity',
		'structure/community:/groupe/{id}/profil' => 'structureCommunity',
		'structure/community:/groupe/{id}/fermes/gerer' => 'structureCommunity',
		'structure/community:/groupe/{id}/fermes' => 'structureCommunity',
		'structure/community:/groupe/{id}/fermes/{section@int}' => 'structureCommunity',
		'structure/community:/groupe/{id}/membres' => 'structureCommunity',
		'structure/community:/groupe/{id}/membres/{section@int}' => 'structureCommunity',
		'structure/community:/groupe/{id}/maraichage' => 'structureCommunity',
		'structure/community:/groupe/{id}/maraichage/{section@int}' => 'structureCommunity',
		'structure/community:/groupe/{id}/comparer' => 'structureCommunity',
		'structure/community:/groupe/{id}/comparer/{section@int}' => 'structureCommunity',
		'structure/community:/groupe/{id}/sous-groupes' => 'structureCommunity',
		'structure/structure:weatherDay' => 'structureWeather',
		'structure/structure:/ferme/{id}/meteo' => 'structureWeather',
		'structure/structure:weatherOpen' => 'structureWeather',
		'structure/structure:breakClose' => 'structureAmap',
		'structure/structure:doClose' => 'structureCommunity',
		'structure/structure:doUpdateCountry' => 'structureCountry',
		'structure/structure:doEnableLegal' => 'structureNotLegal',
	];

	/**
	 * Ce que le témoin poste de plus pour arriver au bout de l'action : le rôle que l'adhésion porte déjà, sans lequel la
	 * page n'a rien à écrire ; la bêta et l'origine que les fonctionnalités lisent dans une liste fermée ; le public et
	 * l'adresse d'une invitation de la mise en route d'une AMAP ; le réglage daté de la TVA que l'historique lit, et la
	 * date d'un choix à annuler ; le nom d'un interstitiel qui existe ; le pays que la structure porte déjà, à vérifier,
	 * écrit tel quel : un pays n'est pas un élément de A, et une valeur calculée se lirait comme tel
	 * (`getAimableInput()`) ; le groupe dont F1 se retire, G7, où le témoin la rattache, et non G3, où F2 l'est aussi :
	 * sur F2, B s'en retirerait à bon droit.
	 *
	 * Un abonnement se crée sous une adresse, un type et une clé du témoin. Une clé se crée sous un nom, sans accès,
	 * pour s'arrêter avant d'émettre son jeton, que signe la paire RSA de l'installation, absente d'un arbre neuf ; une
	 * application se révoque par son client et par la personne qui l'a autorisée. Un groupe désigne la ferme qu'on y
	 * partage, retire, exclut ou duplique, F1, que le témoin administre ; un droit se règle sur un public qui existe,
	 * éteint pour n'écrire à aucune ferme ; la mise en route reçoit une présentation, une promotion et une adresse à
	 * inviter ; la duplication s'arrête sur l'absence de famille cochée, avant de créer une structure, dont la base
	 * sortirait de la transaction. Un sous-groupe se crée et se renomme sous un nom, se clôt, et range le témoin.
	 */
	const INPUTS = [
		'structure/member:doUpdate' => ['role' => 'roleOther'],
		'structure/member:doUpdatePlanningHarvestEntry' => ['viewPlanningHarvestEntry' => Member::PLANT],
		'structure/feature:doUpdateBeta' => ['beta' => 'betaDashboard', 'value' => '0'],
		'structure/feature:doUpdateStart' => ['origin' => 'settings', 'hasStart' => '0'],
		'structure/invite:doCreateCollection' => ['audience' => 'admin', 'emails' => 'banc.collection@example.org'],
		'structure/configuration:updateVatHistory' => ['field' => 'hasVat'],
		'structure/configuration:vatWeigh' => ['field' => 'hasVat', 'value' => '1'],
		'structure/configuration:doDeleteVatHistory' => ['field' => 'hasVat', 'date' => '2026-01-01'],
		'structure/interstitial:/ferme/{id}/interstitiel/{name}' => ['name' => InterstitialLib::SIGNUP_QUOTATION],
		'structure/structure:doUpdateCountry' => ['legalCountry' => \user\UserSetting::FR, 'verifiedCountry' => '1'],
		'structure/structure:doRemoveCommunity' => ['community' => 'structureNetworkShared'],
		'structure/apiKey:doCreate' => ['name' => 'Banc'],
		'structure/apiKey:doRevokeApplication' => ['user' => 'userWitness'],
		'structure/apiKey:doWebhookCreate' => ['url' => 'https://93.184.215.14/hook', 'types' => ['series.task.done'], 'token' => 'accessTokenWitness'],
		'structure/community:shareStructure' => ['structureProducer' => FixtureLib::F1],
		'structure/community:doShareStructure' => ['structureProducer' => FixtureLib::F1],
		'structure/community:doUpdateStructureRight' => ['structureProducer' => FixtureLib::F1, 'right' => 'shareProduction', 'audience' => Community::STAFF, 'value' => '0'],
		'structure/community:doRemoveStructure' => ['structureProducer' => FixtureLib::F1],
		'structure/community:breakMember' => ['member' => 'memberWitnessNetwork'],
		'structure/community:queryDepartments' => ['query' => 'Puy'],
		'structure/community:doUpdateShare' => ['right' => 'shareProduction', 'audience' => Community::MEMBER, 'value' => '0'],
		'structure/community:doStartDescription' => ['description' => 'Le réseau du banc'],
		'structure/community:doStartSections' => ['name' => [1 => 'Promotion du banc']],
		'structure/community:doStartInvites' => ['audience' => 'member', 'emails' => 'banc.reseau@example.org'],
		'structure/community:doUpdateRules' => ['rules' => 'Les règles du banc'],
		'structure/community:doUpdateFeature' => ['feature' => 'hasCommunityVegetable', 'value' => '0'],
		'structure/community:doExcludeStructure' => ['structureProducer' => FixtureLib::F1],
		'structure/community:duplicateStructure' => ['structure' => FixtureLib::F1],
		'structure/community:doDuplicateStructure' => ['structure' => FixtureLib::F1, 'name' => 'Banc', 'copyProduction' => '0', 'copySelling' => '0'],
		'structure/section:doCreate' => ['name' => 'Banc'],
		'structure/section:doUpdate' => ['name' => 'Banc renommé'],
		'structure/section:doUpdateStatus' => ['status' => Section::CLOSED],
		'structure/section:doCompose' => ['users' => 'usersWitness'],
	];

	/**
	 * La personne sans compte d'une ferme se renomme ou se supprime par son compte, désigné par `user`. Un téléphone de
	 * la caisse mobile se coupe par son jeton, cherché parmi ceux des vendeurs de la structure postée. Les invitations de
	 * la mise en route d'une AMAP se créent dans la structure postée, A1 du décor, F1 n'étant pas une AMAP.
	 *
	 * Une clé, une application, un abonnement et son envoi se désignent par leur identifiant, cherché parmi ceux de la
	 * structure postée ; une clé, un abonnement et une application se créent ou s'acceptent sur la structure postée.
	 * Les gestes d'un groupe se jouent sur G7, un réseau que B ne lit pas, où le témoin entre administrateur, et la
	 * duplication sur G5, où B est simple membre.
	 */
	const POSTS = [
		'structure/member:doUpdatePrivate' => ['ghost', 'user'],
		'structure/member:doDeletePrivate' => ['ghost', 'user'],
		'structure/feature:doRevokeMarketMobile' => ['accessTokenMarketMobile', 'id'],
		'structure/invite:doCreateCollection' => ['structureAmap', 'structure'],
		'structure/apiKey:doCreate' => ['structureA', 'structure'],
		'structure/apiKey:doAcceptTos' => ['structureA', 'structure'],
		'structure/apiKey:doRevoke' => ['accessTokenWitness', 'id'],
		'structure/apiKey:doWebhookCreate' => ['structureA', 'structure'],
		'structure/apiKey:doWebhookTest' => ['webhookActive', 'id'],
		'structure/apiKey:doWebhookVerify' => ['webhookPending', 'id'],
		'structure/apiKey:doWebhookEnable' => ['webhookDisabled', 'id'],
		'structure/apiKey:doWebhookPause' => ['webhookActive', 'id'],
		'structure/apiKey:doWebhookResume' => ['webhookPaused', 'id'],
		'structure/apiKey:doWebhookRotate' => ['webhookActive', 'id'],
		'structure/apiKey:doWebhookDelete' => ['webhookActive', 'id'],
		'structure/apiKey:doWebhookResend' => ['webhookDeliveryFailed', 'id'],
		'structure/apiKey:doRevokeApplication' => [\api\Client::class, 'client'],
		'structure/community:doShareStructure' => ['structureNetwork', 'id'],
		'structure/community:doUpdateStructureRight' => ['structureNetworkShared', 'id'],
		'structure/community:doRemoveStructure' => ['structureNetworkShared', 'id'],
		'structure/community:queryDepartments' => ['structureNetwork', 'id'],
		'structure/community:doUpdateShare' => ['structureNetwork', 'id'],
		'structure/community:doStartDescription' => ['structureNetwork', 'id'],
		'structure/community:doStartSections' => ['structureNetwork', 'id'],
		'structure/community:doStartInvites' => ['structureNetwork', 'id'],
		'structure/community:doStartLink' => ['structureNetwork', 'id'],
		'structure/community:doUpdateRules' => ['structureNetwork', 'id'],
		'structure/community:doUpdateFeature' => ['structureNetwork', 'id'],
		'structure/community:doExcludeStructure' => ['structureNetworkShared', 'id'],
		'structure/community:doDuplicateStructure' => ['structureNetworkJoinedShared', 'id'],
	];

	/**
	 * Un rôle, une invitation et l'enquête se créent dans la structure postée, un sous-groupe dans le groupe posté : avec
	 * `structure` à B, B crée chez lui.
	 */
	const ATTACK_A_ONLY = [
		'structure/role:create' => 'le rôle se crée dans la structure postée, que canCreate et acceptRoles bornent',
		'structure/role:doCreate' => 'le rôle se crée dans la structure postée, que canCreate et acceptRoles bornent',
		'structure/invite:createMember' => 'l\'invitation se crée dans la structure postée, que canManage borne à l\'ouverture de la page',
		'structure/invite:doCreateMember' => 'l\'invitation se crée dans la structure postée, que canManage borne à l\'ouverture de la page',
		'structure/invite:doCreateCollection' => 'les invitations se créent dans l\'AMAP postée, que canManage et isAmap bornent',
		'structure/survey:index' => 'l\'enquête se crée pour la structure postée, que canManage borne',
		'structure/survey:doCreate' => 'l\'enquête se crée pour la structure postée, que canManage borne',
		'structure/apiKey:manage' => 'les clés, les applications, l\'historique et les abonnements de la structure postée, que canManageApi borne',
		'structure/apiKey:webhookCreate' => 'le formulaire d\'un abonnement de la structure postée, que canManageApi borne',
		'structure/apiKey:doCreate' => 'la clé se crée pour la structure postée, que canManageApi borne',
		'structure/apiKey:doAcceptTos' => 'le compte connecté accepte les conditions sur la structure postée, que canManageApi borne',
		'structure/section:create' => 'le sous-groupe se crée dans le groupe posté, que canManage et acceptGroupStructure bornent',
		'structure/section:doCreate' => 'le sous-groupe se crée dans le groupe posté, que canManage et acceptGroupStructure bornent',
	];

	const EXCEPTIONS = [
		'structure/invite:/invitation' => 'jeton ou référence signée : l\'invitation se lit par sa clé (InviteLib::getByKey()), tirée au hasard et freinée par ThrottleLib, sous tout compte ou sans compte ; la frontière est le secret, que tout porteur passe',
		'structure/invite:join' => 'ne désigne aucun élément : le formulaire où le compte connecté colle la clé d\'une invitation',
		'structure/invite:welcome' => 'jeton ou référence signée : l\'accueil après l\'acceptation lit l\'invitation par sa clé (InviteLib::getByKey()), et refuse une invitation d\'équipe au compte qui n\'est pas membre de sa structure ; le producteur qu\'il lit aussi (producer) est borné à l\'invitation par matchProducer() et au compte connecté par ProducerLib::getByAmapAndProducer()',
		'structure/producerSurvey:doUpdate' => 'ne désigne aucun élément : le questionnaire du compte connecté, rendu par getElement() sans lire l\'identifiant posté',
		'structure/producerSurvey:update' => 'ne désigne aucun élément : le questionnaire du compte connecté, rendu par getElement() sans lire l\'identifiant posté',
		'structure/communityAddress:/reseau/' => 'ne désigne aucun élément : la racine du domaine des réseaux, qui renvoie à l\'accueil du site',
		'structure/communityAddress:/reseau/robots.txt' => 'ne désigne aucun élément : la consigne aux moteurs de recherche, la même pour tous les réseaux',
		'structure/communityAddress:/reseau/{fqn}' => 'page publique d\'un réseau : ses formations publiées, ses relevés de prix ouverts au public et le nombre de ses questions publiées, servis sans connexion',
		'structure/selector:index' => 'ne désigne aucun élément hors du compte connecté : la structure postée se cherche parmi les siennes (ccStructureUser, posé par main\\PageLib à l\'ouverture de toute page), et une autre ne désigne rien',
		'structure/tip:click' => 'ne désigne aucun élément : un conseil désigné par son nom, dans la liste fermée de TipLib::getList(), noté sur le compte connecté',
		'structure/tip:close' => 'ne désigne aucun élément : un conseil désigné par son nom, dans la liste fermée de TipLib::getList(), noté sur le compte connecté',
		'structure/visitor:/autres-groupes' => 'ne désigne aucun élément : la page liste les groupes dont le compte connecté n\'est pas membre, s\'ouvre aux seuls comptes de StructureSetting::$visitorUsers (MemberLib::isVisitorOnline()) et répond 404 à tout autre',
	];

	const OUTSIDE = [
		'Page de l\'administration du site, fermée par validateSuper(), qui ne désigne aucun élément : servie en GET et en POST, elle n\'est pas un ->get() qu\'EXCEPTIONS prendrait, et rejouée par POSTS elle refuserait le témoin, qui n\'est pas de l\'équipe' => [
			'structure/admin/index:index',
		],
		'Jeton ou référence signée : l\'acceptation d\'une invitation la lit par sa clé (InviteLib::getByKey()), comme sa page /invitation en EXCEPTIONS ; le banc désigne un élément par son identifiant, pas par une clé' => [
			'structure/invite:doJoin',
		],
	];

	const BREACHES = [];

	const UNJUDGED = [
		'structure/admin/index:doUpdateProducerType' => 'validateSuper() à l\'entrée de la page : l\'administrateur de A n\'est pas de l\'équipe',
		'structure/admin/index:updateProducerType' => 'validateSuper() à l\'entrée de la page : l\'administrateur de A n\'est pas de l\'équipe',
	];

	protected function getTransactionModel(): \ModuleModel {
		return Member::model();
	}

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/**
	 * L'équipe, les rôles et les fonctionnalités d'une ferme, désignés par la structure de l'adresse, dont l'attaque (b)
	 * rejoue (a) ; la fiche d'une adhésion et celle d'un rôle, désignées par leur identifiant ; le formulaire qui renomme
	 * une personne sans compte, désignée par son compte ; l'écran et le formulaire des clés de la structure postée, une
	 * ligne de son historique, la clé du témoin à renouveler, les types qu'ouvre une clé, l'abonnement coupé pour sa clé ;
	 * les panneaux d'un groupe sur G7, sa fermeture et sa duplication sur G5 ; les réglages d'une ferme sur F1 et ceux
	 * d'une AMAP sur A1, par la structure de l'adresse ; la fiche de F1, fermée à qui n'en est pas membre.
	 */
	protected static function getGetRoutes(): array {
		return [
			'structure/member:/ferme/{id}/equipe' => ['structureA', 'id'],
			'structure/member:show' => [Member::class, 'id'],
			'structure/member:updatePrivate' => ['ghost', 'user'],
			'structure/role:/ferme/{id}/roles' => ['structureA', 'id'],
			'structure/role:show' => [Role::class, 'id'],
			'structure/feature:/ferme/{id}/fonctionnalites' => ['structureA', 'id'],
			'structure/apiKey:manage' => ['structureA', 'structure'],
			'structure/apiKey:logResponse' => [\api\Log::class, 'id'],
			'structure/apiKey:create' => ['accessTokenWitness', 'renew'],
			'structure/apiKey:webhookCreate' => ['structureA', 'structure'],
			'structure/apiKey:webhookTypes' => ['accessTokenWitness', 'token'],
			'structure/apiKey:webhookToken' => ['webhookDisabledToken', 'id'],
			'structure/community:shareStructure' => ['structureNetwork', 'id'],
			'structure/community:breakClose' => ['structureNetworkJoined', 'id'],
			'structure/community:breakMember' => ['structureNetwork', 'id'],
			'structure/community:breakLeave' => ['structureNetwork', 'id'],
			'structure/community:duplicateStructure' => ['structureNetworkJoinedShared', 'id'],
			'structure/index:/ferme/{id}/configuration/production' => ['structureA', 'id'],
			'structure/index:/ferme/{id}/configuration/commercialisation' => ['structureA', 'id'],
			'structure/index:/ferme/{id}/configuration/distributions' => ['structureAmap', 'id'],
			'structure/index:/ferme/{id}/configuration/adherents' => ['structureAmap', 'id'],
			'structure/profile:/ferme/{id}' => ['structureA', 'id'],
		];
	}

	/** Le formulaire et la création d'un rôle, d'une invitation et de l'enquête, sur la structure postée. */
	protected static function getCreateRoutes(): array {
		return [
			'structure/role:create' => ['structureA', 'structure'],
			'structure/role:doCreate' => ['structureA', 'structure'],
			'structure/invite:createMember' => ['structureA', 'structure'],
			'structure/invite:doCreateMember' => ['structureA', 'structure'],
			'structure/survey:index' => ['structureA', 'structure'],
			'structure/survey:doCreate' => ['structureA', 'structure'],
			'structure/section:create' => ['structureNetwork', 'structure'],
			'structure/section:doCreate' => ['structureNetwork', 'structure'],
		];
	}

	/**
	 * La page des types d'une clé et la révocation d'une application cherchent la clé ou l'application parmi celles de
	 * la structure postée, et disent leur absence par un `NotExpectedAction` levé dans l'action, juste sous le test qui
	 * la constate : B, qui poste la clé ou l'application de A avec sa propre structure, reçoit ce refus. Les lignes se
	 * relisent dans la page, pour que le refus reconnu reste celui-là quand la page bouge.
	 */
	protected function isRefusedResponse(\Throwable $thrown): bool {

		return (
			$thrown instanceof \NotExpectedAction and
			$thrown->getFile() === LIME_DIRECTORY.'/base/structure/page/apiKey.p.php' and
			in_array($thrown->getLine(), self::getApiKeyAbsentLines(), TRUE)
		);

	}

	/** Les lignes de `apiKey.p.php` qui lèvent l'absence d'une clé ou d'une application de la structure postée. */
	private static function getApiKeyAbsentLines(): array {

		$lines = [];

		foreach(file(LIME_DIRECTORY.'/base/structure/page/apiKey.p.php') as $index => $line) {

			if(in_array(trim($line), ['if($cAccessToken->empty()) {', 'if($eAccessToken === NULL) {'], TRUE)) {
				// La ligne qui suit le test, comptée à partir de 1
				$lines[] = $index + 2;
			}

		}

		return $lines;

	}

	/**
	 * La personne sans compte de A n'est pas dans la structure de B : `deleteGhostUser()` borne sa suppression à la
	 * structure postée, et B, qui gère la sienne, y répond comme le témoin, sa requête partant bornée à zéro ligne.
	 */
	protected function getBoundedInAttackB(): array {
		return [
			'structure/member:doDeletePrivate' => 'la suppression se borne à la structure postée, où la personne de A n\'est pas',
		];
	}

	/**
	 * Ce que les gestes écrivent hors de la ligne de leur élément : l'adhésion d'une personne sans compte, qu'ils
	 * retirent ou renomment avec son compte ; les ateliers d'une ferme, que `doUpdateProductions` recrée sans toucher à
	 * la ligne de son système ; l'historique de la TVA, que les gestes de la configuration et de la structure datent ; les
	 * groupes auxquels une ferme est rattachée, dont `doRemoveCommunity` la retire ; les jetons d'une application, que
	 * `doRevokeApplication` révoque. Lus dans la table, le cache des ateliers étant tenu hors de la transaction.
	 */
	protected function getTrace(\Element $eElement): array {

		if($eElement instanceof \user\User) {

			return Member::model()
				->select(['id', 'structure', 'role', 'status'])
				->whereUser($eElement)
				->getCollection()
				->getArrayCopy();

		}

		if($eElement instanceof Configuration) {
			return $this->getConfigurationHistory($eElement['structure']);
		}

		if($eElement instanceof Structure) {

			return [
				$this->getConfigurationHistory($eElement),
				Affiliation::model()
					->select(['id', 'structureCommunity'])
					->whereStructureProducer($eElement)
					->sort(['id' => SORT_ASC])
					->getCollection()
					->getArrayCopy(),
			];

		}

		if($eElement instanceof \api\Client) {

			return \api\AccessToken::model()
				->select(['id', 'revoked'])
				->whereClient($eElement)
				->sort(['id' => SORT_ASC])
				->getCollection()
				->getArrayCopy();

		}

		if($eElement instanceof System) {

			return Production::model()
				->select(['id', 'fqn'])
				->whereStructure($eElement['structure'])
				->sort(['id' => SORT_ASC])
				->getCollection()
				->getArrayCopy();

		}

		return [];

	}

	private ?\Closure $encrypterPrevious = NULL;
	private ?\Closure $decrypterPrevious = NULL;
	private ?\Closure $forumOpenPrevious = NULL;
	private ?string $openMeteoKeyPrevious = NULL;

	/** La structure sous laquelle `AttackBenchSecondFixture` fait monter une saisie, F1 hors de ses fabriques. */
	protected Structure $eStructure;

	/**
	 * Sous un préfixe Redis propre au processus : les rôles, les ateliers et le système d'une structure se lisent dans un
	 * cache partagé, qu'un autre processus remplit sans voir la transaction du banc. Le rôle que le banc vient de créer
	 * y manquait alors au témoin de `role:show`, et les autres processus y lisaient un rôle jamais validé.
	 *
	 * Le secret d'un abonnement se chiffre par la clé de l'installation, absente d'un arbre neuf : le banc le chiffre
	 * à sa façon, comme `framework/api/test/WebhookFixture.t.php`, et rend la sienne à l'installation en tearDown().
	 *
	 * La communauté, fermée comme en production : ouverte, elle reprend la fiche d'une ferme à qui y entre, par un renvoi
	 * qui précède toute lecture (`profile.p.php`), et le témoin n'éprouverait plus la fiche.
	 *
	 * La clé de la météo, factice : sans elle, aucune prévision ne se lit (`createStructureWeather()`).
	 *
	 * Les réglages passent avant ce qui peut lever : tearDown() tourne aussi après un setUp() manqué, et les rend tous.
	 */
	public function setUp(): void {

		$this->encrypterPrevious = \api\ApiSetting::setWebhookEncrypter(fn(string $secret): string => 'banc:'.strrev($secret));
		$this->decrypterPrevious = \api\ApiSetting::setWebhookDecrypter(fn(string $encrypted): ?string => str_starts_with($encrypted, 'banc:') ? strrev(substr($encrypted, 5)) : NULL);

		$this->forumOpenPrevious = \main\MainSetting::$forumOpen;
		\main\MainSetting::$forumOpen = fn(\user\User $eUser): bool => FALSE;

		$this->openMeteoKeyPrevious = StructureSetting::$openMeteoKey;
		StructureSetting::$openMeteoKey = 'banc';

		\RedisCache::setPrefix($this->getRedisPrefix());

		parent::setUp();

		$this->setUpAttackers();

		$this->eStructure = StructureLib::getById(FixtureLib::F1);

	}

	/**
	 * Ce que la transaction a écrit a pu entrer dans le cache du banc, qui survit à son annulation et s'efface en entier
	 * sous son préfixe, et la configuration et les fonctionnalités de F1 dans le mémo du processus, comme les
	 * fonctionnalités de G2 et de G7, la demande des groupes et les adhésions du témoin à A1, G2, G5 et G7, et de B à G5
	 * et G6.
	 */
	public function tearDown(): void {

		\api\ApiSetting::setWebhookEncrypter($this->encrypterPrevious);
		\api\ApiSetting::setWebhookDecrypter($this->decrypterPrevious);
		\main\MainSetting::$forumOpen = $this->forumOpenPrevious;
		StructureSetting::$openMeteoKey = $this->openMeteoKeyPrevious;

		parent::tearDown();

		\RedisCache::setPrefix('');

		$client = \Cache::redis()->getClient();
		$keys = $client->keys($this->getRedisPrefix().'*');

		if($keys !== []) {
			$client->del(...$keys);
		}

		$eStructure = new Structure(['id' => FixtureLib::F1]);

		ConfigurationLib::forget($eStructure);
		FeatureLib::forget($eStructure);
		FeatureLib::forget(new Structure(['id' => FixtureLib::G2]));
		FeatureLib::forget(new Structure(['id' => FixtureLib::G7]));
		$this->forgetCommunities();
		MemberLib::clearCache();

	}

	private function getRedisPrefix(): string {
		return 'structure-attack-bench-'.getmypid().':';
	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testMember(): void {
		$this->attackModule(Member::class);
	}

	public function testRole(): void {
		$this->attackModule(Role::class);
	}

	public function testSystem(): void {
		$this->attackModule(System::class);
	}

	public function testConfiguration(): void {
		$this->attackModule(Configuration::class);
	}

	public function testFeature(): void {
		$this->attackModule(Feature::class);
	}

	public function testInvite(): void {
		$this->attackModule(Invite::class);
	}

	public function testProduction(): void {
		$this->attackModule(Production::class);
	}

	public function testSurvey(): void {
		$this->attackModule(Survey::class);
	}

	public function testStructure(): void {
		$this->attackModule(Structure::class);
	}

	public function testSection(): void {
		$this->attackModule(Section::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	/**
	 * Les routes qui ouvrent une structure par un autre champ que `structure`, ou par `structure` quand un élément posté
	 * s'y cherche, et y désignent en plus quelque chose de A, rejouées en (b) sur une structure que B tient
	 * (`getStructureAimed()`) : un abonnement qui porte la clé de A, la ferme de A qu'un groupe partage, retire, exclut
	 * ou duplique, l'adhésion du témoin à un groupe, le groupe dont A se retire.
	 */
	protected static function getStructureFields(): array {
		return [
			'structure/apiKey:doWebhookCreate' => 'structure',
			'structure/community:shareStructure' => 'id',
			'structure/community:doShareStructure' => 'id',
			'structure/community:doUpdateStructureRight' => 'id',
			'structure/community:doRemoveStructure' => 'id',
			'structure/community:doExcludeStructure' => 'id',
			'structure/community:breakMember' => 'id',
			'structure/community:duplicateStructure' => 'id',
			'structure/community:doDuplicateStructure' => 'id',
			'structure/structure:doRemoveCommunity' => 'id',
		];
	}

	/**
	 * Les gestes d'un groupe se jouent pour le témoin sur G7 ou G5, et pour B sur G6, un réseau du décor que ce banc ne
	 * joue pas ailleurs, dont B devient administrateur le temps de la transaction (`replayAimed()`).
	 */
	protected static function getStructureAimed(int $structure): ?int {

		return match($structure) {
			FixtureLib::F1 => FixtureLib::F2,
			FixtureLib::G7, FixtureLib::G5 => FixtureLib::G6,
			default => NULL,
		};

	}

	/**
	 * B administre G6 pour les gestes d'un groupe, qui demande à ses fermes ce que G7 et G5 demandent à F1, et tient
	 * sur F2 une clé valable pour l'abonnement : sans elle, la page refuserait F2 avant de chercher la clé de A parmi
	 * les siennes. La clé de B se retire après le rejeu ; l'adhésion reste le temps de la transaction, G6 n'étant joué
	 * par aucune autre route.
	 */
	protected function replayAimed(string $key, array $input, array $address, \Closure $replay): array {

		if(str_starts_with($key, 'structure/community:')) {

			$eStructure = StructureLib::getById(FixtureLib::G6);

			$this->join($this->eUserAttacker, $eStructure, 'admin');
			$this->askProduction($eStructure);

		}

		if($key !== 'structure/apiKey:doWebhookCreate') {
			return $replay($input, $address);
		}

		$eAccessToken = $this->createAccessToken($this->eUserAttacker, FixtureLib::F2);

		try {
			return $replay($input, $address);
		} finally {
			// Écriture directe, comme la clé qu'elle retire (`createAccessToken()`)
			\api\AccessToken::model()->delete($eAccessToken);
		}

	}

	/**
	 * Les gestes visés refusent l'élément de A sans le nommer : la ferme, le groupe ou la clé se relisent parmi ceux de la
	 * structure de l'adresse, et leur absence se dit par le message du champ (`FailAction`), par un renvoi aux fermes
	 * de B dans son groupe, ou par un refus levé sur la ligne qui compare l'adhésion au groupe ou qui cherche la ferme
	 * dans le périmètre du groupe. Les lignes se relisent dans la page, pour que le refus reconnu reste celui-là quand
	 * la page bouge.
	 */
	protected function isRefusedAimedResponse(string $key, \Throwable $thrown): bool {

		return match($key) {
			'structure/apiKey:doWebhookCreate' => $this->isFailed($thrown, 'Webhook::token.check'),
			'structure/community:doShareStructure' => $this->isFailed($thrown, 'Affiliation::structureProducer.check'),
			'structure/community:doUpdateStructureRight',
			'structure/community:doRemoveStructure',
			'structure/community:doExcludeStructure' => $this->isFailed($thrown, 'Affiliation::structureProducer.remove'),
			'structure/structure:doRemoveCommunity' => $this->isFailed($thrown, 'Affiliation::structureCommunity.remove'),
			'structure/community:shareStructure' => (
				$thrown instanceof \RedirectAction and
				new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($thrown) === StructureUi::urlCommunityFarmsMine(StructureLib::getById(FixtureLib::G6))
			),
			'structure/community:breakMember' => (
				$thrown instanceof \NotAllowedAction and
				$this->isThrownAt($thrown, 'base/structure/page/community.p.php', '$data->eMember[\'structure\'][\'id\'] !== $data->eStructure[\'id\']', 2)
			),
			'structure/community:duplicateStructure',
			'structure/community:doDuplicateStructure' => (
				$thrown instanceof \NotExistsAction and
				$this->isThrownAt($thrown, 'base/structure/page/community.p.php', 'getStructureInScope(')
			),
			default => FALSE,
		};

	}

	private function isFailed(\Throwable $thrown, string $fail): bool {
		return ($thrown instanceof \FailAction and $thrown->getFailWatch()->has($fail));
	}

	/**
	 * Une invitation et une adhésion de B reçoivent un rôle, un sous-groupe ou une personne sans compte de A. Un rôle est
	 * propre à sa structure (`RoleLib::createForStructure()`), comme un sous-groupe et une personne sans compte.
	 */
	protected static function getSecondElements(): array {
		return [
			'structure/invite:doCreateMember' => [
				'memberRole' => 'Invite::memberRole.check',
				'memberSection' => 'Invite::memberSection.check',
				'member' => 'Invite::member.check',
			],
			'structure/invite:doUpdateRole' => [
				'memberRole' => 'Invite::memberRole.check',
				'memberSection' => 'Invite::memberSection.check',
			],
			'structure/member:doUpdate' => ['role' => 'Member::role.known'],
		];
	}

	/**
	 * Un rôle neuf de la structure ouverte, une personne sans compte de son équipe, une invitation qu'elle envoie, et
	 * l'adhésion d'une personne fictive qu'elle compte dans son équipe : B ne change pas son propre rôle (`canUpdateRole()`).
	 */
	protected function createSecondInput(string $key, string $field): array {

		$eStructure = $this->eStructure;

		return match($key) {
			'structure/invite:doCreateMember' => [
				'email' => 'banc.'.uniqid().'@example.org',
				'memberRole' => $this->createRole($eStructure),
				'memberSection' => $this->createSectionOf($eStructure),
				'member' => MemberLib::getByUserAndStructure($this->createGhost($eStructure), $eStructure),
			],
			'structure/invite:doUpdateRole' => ['id' => $this->createInvite($eStructure), 'memberRole' => $this->createRole($eStructure), 'memberSection' => $this->createSectionOf($eStructure)],
			'structure/member:doUpdate' => ['id' => $this->createMemberFictive($eStructure), 'role' => $this->createRole($eStructure)],
		};

	}

	/** Les invitations et les adhésions de B qui portent le rôle, le sous-groupe ou la personne. */
	protected function getSecondTrace(string $key, string $field, \Element $eElement): array {

		return match($field) {
			'memberRole' => [Invite::model()->whereMemberRole($eElement)->count()],
			'memberSection' => [Invite::model()->whereMemberSection($eElement)->count()],
			'member' => [Invite::model()->whereMember($eElement)->count()],
			'role' => [Member::model()->whereRole($eElement)->count()],
		};

	}

	/**
	 * Un sous-groupe ouvert de la structure. Le produit n'en ouvre qu'à un groupe, mais la borne de l'invitation ne lit que
	 * la liste de ceux de la structure (`invite.p.php`, `SectionLib::getByStructure()`), quelle qu'elle soit.
	 */
	private function createSectionOf(Structure $eStructure): Section {

		$eSection = new Section([
			'structure' => StructureLib::getById($eStructure['id']),
			'name' => 'Banc '.substr(uniqid(), -8),
			'users' => [],
		]);

		// Sans build() : il jugerait le nom saisi, que le banc fixe à une valeur valide
		SectionLib::create($eSection);

		return $eSection;

	}

	/** L'adhésion active d'un compte fictif à la structure, sous un rôle neuf. */
	private function createMemberFictive(Structure $eStructure): Member {

		$eUser = new \user\User([
			'firstName' => 'Banc',
			'lastName' => uniqid(),
			'email' => 'structure-attack-bench-'.uniqid().'@example.org',
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE,
		]);

		// Sans build() : le domaine réservé et uniqid() assurent ce qu'il vérifierait de l'adresse
		\user\UserLib::create($eUser);

		$eMember = new Member([
			'user' => $eUser,
			'structure' => $eStructure,
			'role' => $this->createRole($eStructure),
			'status' => Member::IN,
		]);

		// Sans build(), comme le pose InviteLib::accept()
		MemberLib::create($eMember);

		return $eMember;

	}

	/**
	 * L'adhésion du témoin à F1 : ses préférences ne s'écrivent que sur l'adhésion de la personne connectée (`canSelf`),
	 * donc une adhésion neuve d'un autre compte ferait refuser le témoin, et la route resterait non jugée. Le rôle se
	 * change sur l'adhésion d'un autre membre de F1, la personne chargée du planning.
	 */
	protected function createElement(string $element): \Element {

		return match($element) {
			Member::class => $this->getMemberF1('decor.f1.admin@example.org'),
			'memberOther' => $this->getMemberF1('decor.f1.planning@example.org'),
			'roleOther' => $this->getMemberF1('decor.f1.planning@example.org')['role'],
			'memberWitnessNetwork' => MemberLib::getByUserAndStructure($this->eUserWitness, $this->createStructureNetwork()),
			Role::class => $this->createRole(),
			System::class => SystemLib::getByStructure(StructureLib::getById(FixtureLib::F1)),
			Structure::class, 'structureA' => StructureLib::getById(FixtureLib::F1),
			'ghost' => $this->createGhost(),
			// Relues en base par readByStructure() et non par conf(), dont le mémo survit à l'annulation de la transaction
			Configuration::class => ConfigurationLib::readByStructure(StructureLib::getById(FixtureLib::F1)),
			Feature::class => FeatureLib::readByStructure(StructureLib::getById(FixtureLib::F1)),
			'configurationHr' => $this->createConfigurationHr(),
			'accessTokenMarketMobile' => $this->createAccessTokenMarketMobile(),
			'structureAmap' => $this->createStructureAmap(),
			'structureCountry' => $this->createStructureCountry(),
			'structureWeather' => $this->createStructureWeather(),
			'structureCommunity' => $this->createStructureCommunity(),
			'structureNotLegal' => $this->createStructureNotLegal(),
			'structureNetwork' => $this->createStructureNetwork(),
			'structureNetworkShared' => $this->createStructureNetworkShared(),
			'structureNetworkJoined' => $this->createStructureNetworkJoined(),
			'structureNetworkJoinedShared' => $this->createStructureNetworkJoinedShared(),
			'accessTokenWitness' => $this->createAccessTokenWitness(),
			\api\Client::class => $this->createClientApplication(),
			\api\Log::class => $this->createLog(),
			'webhookActive' => $this->createWebhook(\api\Webhook::ACTIVE),
			'webhookPending' => $this->createWebhook(\api\Webhook::PENDING),
			'webhookPaused' => $this->createWebhook(\api\Webhook::PAUSED),
			'webhookDisabled' => $this->createWebhook(\api\Webhook::DISABLED, \api\Webhook::GONE),
			'webhookDisabledToken' => $this->createWebhook(\api\Webhook::DISABLED, \api\Webhook::TOKEN),
			'webhookDeliveryFailed' => $this->createWebhookDeliveryFailed(),
			Invite::class => $this->createInvite(),
			Production::class => $this->createProduction(),
			Survey::class => $this->createSurvey(),
			Section::class => $this->createSection(),
		};

	}

	protected function getInput(string $name, mixed $value): mixed {

		if(in_array($value, ['roleOther', 'accessTokenWitness', 'memberWitnessNetwork', 'structureNetworkShared'], TRUE)) {
			return $this->fabricate($value)['id'];
		}

		if($value === 'userWitness') {
			return $this->eUserWitness['id'];
		}

		if($value === 'usersWitness') {
			return [$this->eUserWitness['id']];
		}

		return $value;

	}

	private function getMemberF1(string $email): Member {

		return Member::model()
			->select(Member::getSelection())
			->whereStructure(FixtureLib::F1)
			->whereUser(\user\UserLib::getByEmail($email))
			->get();

	}

	/** Un rôle public de la structure, F1 par défaut, que `Role::acceptUpdate()` laisse modifier et supprimer. */
	private function createRole(Structure $eStructure = new Structure(['id' => FixtureLib::F1])): Role {

		$eRole = new Role([
			'structure' => StructureLib::getById($eStructure['id']),
			// Vingt caractères au plus (`structure.yml`), uniques dans la structure
			'name' => 'Banc '.substr(uniqid(), -8),
			// Un rôle créé par l'écran n'a pas de nom système, que `Role::isGhost()` lit
			'fqn' => NULL,
			'productionObserve' => FALSE,
		]);

		// Sans build() : il jugerait le nom et les droits saisis, que le banc fixe à des valeurs valides
		RoleLib::create($eRole);

		return $eRole;

	}

	/** La configuration de F1, dont les fonctionnalités allument la production et la RH. */
	private function createConfigurationHr(): Configuration {

		$eStructure = StructureLib::getById(FixtureLib::F1);

		$fw = new \FailWatch();

		$eFeature = FeatureLib::readByStructure($eStructure);
		$eFeature->build(['production', 'hasHr'], ['production' => '1', 'hasHr' => '1']);

		$fw->validate();

		FeatureLib::update($eFeature, ['production', 'hasHr']);

		return ConfigurationLib::readByStructure($eStructure);

	}

	/**
	 * Un téléphone de la caisse mobile du témoin, vendeur de F1 : un jeton d'une application officielle. Sans build(),
	 * comme `selling\MarketMobileApiTest` : `ClientLib::create()` ne pose que des clients tiers, et le jeton ne s'écrit que
	 * par sa délivrance.
	 */
	private function createAccessTokenMarketMobile(): \api\AccessToken {

		$eClient = new \api\Client([
			'clientId' => 'banc-'.bin2hex(random_bytes(8)),
			'name' => 'Banc caisse mobile',
			'redirectUris' => ['https://example.org/callback'],
			'isConfidential' => FALSE,
			'isPersonal' => FALSE,
			'isOfficial' => TRUE,
		]);

		\api\ClientCrud::create($eClient);

		$eAccessToken = new \api\AccessToken([
			'tokenId' => str_pad(bin2hex(random_bytes(16)), 128, '0'),
			'client' => $eClient,
			'user' => $this->eUserWitness,
			'reference' => NULL,
			'name' => 'Téléphone du banc',
			'scopes' => [],
			'expiryDateTime' => '2099-12-31 00:00:00',
			'revoked' => FALSE,
		]);

		\api\AccessTokenCrud::create($eAccessToken);

		return $eAccessToken;

	}

	/** A1, l'AMAP du décor, dont le témoin devient administrateur le temps de la transaction. */
	private function createStructureAmap(): Structure {

		$eStructure = StructureLib::getById(FixtureLib::A1);

		$this->joinWitness($eStructure);

		return $eStructure;

	}

	/**
	 * A1 posée à Tallende, avec la prévision de sa case pour aujourd'hui et demain. Elle s'écrit par `WeatherLib::refresh()`,
	 * comme le cron, dans le cache préfixé du banc, et un double tient lieu du service extérieur.
	 */
	private function createStructureWeather(): Structure {

		$eStructure = $this->createStructureAmap();

		$eSystem = SystemLib::getByStructure($eStructure);
		$eSystem['place'] = 'Tallende';
		$eSystem['placeLngLat'] = [3.13, 45.67];
		$eSystem['placeDepartment'] = '63';

		// Sans build() : il jugerait le lieu saisi, que le banc fixe ; avec son département, que `update()` demanderait sinon
		// à un service extérieur
		SystemLib::update($eSystem, ['place', 'placeLngLat', 'placeDepartment']);

		$cell = WeatherLib::getCell($eSystem['placeLngLat']);

		WeatherLib::setFetcher(fn(array $cells, string $model): array => array_map(fn() => $this->getForecast(), $cells));

		try {
			WeatherLib::refresh([WeatherLib::getCellId($cell) => $cell]);
		} finally {
			WeatherLib::setFetcher(NULL);
		}

		return $eStructure;

	}

	/** Toutes les heures d'aujourd'hui et de demain, dans la forme que rend `WeatherLib::parse()`. */
	private function getForecast(): array {

		$forecast = ['hours' => [], 'days' => []];

		foreach([\Clock::date(), date('Y-m-d', \Clock::shift('+1 DAY'))] as $date) {

			for($hour = 0; $hour < 24; $hour++) {
				$forecast['hours'][] = ['time' => $date.' '.sprintf('%02d', $hour).':00', 'temperature' => 10.0, 'code' => 3, 'rain' => 20, 'mm' => 0.0, 'wind' => 12.0, 'gust' => 25.0, 'day' => TRUE];
			}

			$forecast['days'][] = ['date' => $date, 'min' => 6.0, 'max' => 16.0, 'code' => 3, 'rain' => 20, 'mm' => 0.0, 'gust' => 25.0];

		}

		return $forecast;

	}

	/**
	 * G2, le groupe de formation du décor, dont le témoin devient administrateur le temps de la transaction, son tableau
	 * de bord du maraîchage allumé : un groupe de formation tient ses fermes d'élèves et ses sous-groupes sans réglage, mais
	 * pas le maraîchage.
	 */
	private function createStructureCommunity(): Structure {

		$eStructure = StructureLib::getById(FixtureLib::G2);

		$this->joinWitness($eStructure);

		// Sans build() : il ne jugerait que le booléen, que le banc fixe ; la page vérifie avant lui que le type du groupe
		// accepte la fonctionnalité, ce qu'un groupe de formation fait (CommunityFeatureLib)
		$eFeature = FeatureLib::readByStructure($eStructure);
		$eFeature['hasCommunityVegetable'] = TRUE;

		FeatureLib::update($eFeature, ['hasCommunityVegetable']);

		return $eStructure;

	}

	/**
	 * A1 avec une existence juridique dont le pays reste à vérifier, seul état où `doUpdateCountry` s'ouvre
	 * (`isNotVerifiedCountry()`). Le décor ne fixe ni l'un ni l'autre sur A1 : une base de dev le porte, l'installation de
	 * la copie publiée pose le pays vérifié. Le banc pose l'état au lieu de le trouver.
	 */
	private function createStructureCountry(): Structure {

		$eStructure = $this->createStructureAmap();
		$eStructure['isLegal'] = TRUE;
		$eStructure['verifiedCountry'] = FALSE;

		// Sans build(), comme createStructureNotLegal() : le banc pose l'état que la route ouvre
		StructureLib::update($eStructure, ['isLegal', 'verifiedCountry']);

		return $eStructure;

	}

	/** F1, sans existence juridique le temps de la transaction. */
	private function createStructureNotLegal(): Structure {

		$eStructure = StructureLib::getById(FixtureLib::F1);
		$eStructure['isLegal'] = FALSE;

		// Sans build() : il remettrait la colonne à vrai, qu'il impose à un producteur créé ; le banc pose l'état d'une
		// ferme sans existence juridique, que la route ouvre
		StructureLib::update($eStructure, ['isLegal']);

		return $eStructure;

	}

	/** Le témoin administrateur d'une structure du décor le temps de la transaction. */
	private function joinWitness(Structure $eStructure): void {
		$this->join($this->eUserWitness, $eStructure, 'admin');
	}

	/** Une adhésion active du compte à une structure du décor, sous le rôle donné, le temps de la transaction. */
	private function join(\user\User $eUser, Structure $eStructure, string $role): void {

		if(MemberLib::getByUserAndStructure($eUser, $eStructure)->notEmpty()) {
			return;
		}

		// Sans build() : il jugerait le rôle et le statut saisis, que le banc fixe à un rôle de la structure et à une
		// adhésion active, comme les pose InviteLib::accept()
		MemberLib::create(new Member([
			'user' => $eUser,
			'structure' => $eStructure,
			'role' => RoleLib::getOne($eStructure, $role),
			'status' => Member::IN,
		]));

		// Les adhésions du témoin, lues une fois par processus, se relisent avec la structure
		MemberLib::clearCache();

	}

	/** G7, un réseau du décor dont B n'est ni membre ni lecteur, que le témoin administre le temps de la transaction. */
	private function createStructureNetwork(): Structure {

		$eStructure = StructureLib::getById(FixtureLib::G7);

		$this->joinWitness($eStructure);

		return $eStructure;

	}

	/**
	 * G7, auquel F1 est rattachée (`shareF1()`) : les gestes sur une ferme du groupe la cherchent parmi celles qui y sont
	 * rattachées, et la duplication parmi celles qui l'accordent.
	 */
	private function createStructureNetworkShared(): Structure {
		return $this->shareF1($this->createStructureNetwork());
	}

	/**
	 * G5, un réseau du décor que le témoin administre et dont B devient simple membre, le temps de la transaction : la
	 * garde qui refuse B y est le droit d'administrer ou de dupliquer, et non la lecture du groupe, que G7 lui refuse
	 * déjà. Un autre groupe que G7, pour que B reste étranger à G7 dans les routes qui suivent.
	 */
	private function createStructureNetworkJoined(): Structure {

		$eStructure = StructureLib::getById(FixtureLib::G5);

		$this->joinWitness($eStructure);
		$this->join($this->eUserAttacker, $eStructure, 'member');

		return $eStructure;

	}

	/** G5, auquel F1 est rattachée, comme G7 dans `createStructureNetworkShared()`. */
	private function createStructureNetworkJoinedShared(): Structure {
		return $this->shareF1($this->createStructureNetworkJoined());
	}

	/**
	 * Le réseau, auquel le témoin rattache F1, et dont il demande à F1 la lecture et la duplication de sa production pour
	 * l'équipe du réseau, que F1 accorde.
	 */
	private function shareF1(Structure $eStructure): Structure {

		$eStructureProducer = StructureLib::getById(FixtureLib::F1);

		if(AffiliationLib::isAffiliated($eStructureProducer, $eStructure)) {
			return $eStructure;
		}

		$this->askProduction($eStructure);

		AffiliationLib::create(new Affiliation([
			'user' => $this->eUserWitness,
			'structureProducer' => $eStructureProducer,
			'structureCommunity' => $eStructure,
		]));

		return $eStructure;

	}

	/** Le réseau demande la lecture et la duplication de la production de ses fermes pour son équipe. */
	private function askProduction(Structure $eStructure): void {

		$eCommunity = CommunityLib::getByStructure($eStructure);
		$eCommunity['shareProduction'] = \Set::fromArray([Community::STAFF]);
		$eCommunity['shareProductionDuplicate'] = \Set::fromArray([Community::STAFF]);

		// Sans build() : la demande du réseau se règle d'un droit et d'un public à la fois par doUpdateShare, que le
		// banc rejoue de son côté ; ici elle n'est que le décor du rattachement
		CommunityLib::update($eCommunity, ['shareProduction', 'shareProductionDuplicate']);
		$this->forgetCommunities();

	}

	/**
	 * La demande d'un groupe est mémoïsée pour le processus (`Structure::community()`), sans méthode pour l'oublier :
	 * celle que la transaction a écrite, puis annulée, se relirait d'une route à l'autre et d'un test au suivant.
	 */
	private function forgetCommunities(): void {
		new \ReflectionProperty(Structure::class, 'eCommunity')->setValue(NULL, []);
	}

	/** Une clé personnelle du témoin sur F1, valable, que les abonnements portent et que `create` renouvelle. */
	private function createAccessTokenWitness(): \api\AccessToken {
		return $this->createAccessToken($this->eUserWitness, FixtureLib::F1);
	}

	/** Une clé personnelle du compte sur la structure, valable. */
	private function createAccessToken(\user\User $eUser, int $structure): \api\AccessToken {

		// Écriture directe : une clé naît d'un jeton signé par `PersonalAccessTokenLib::issue()`, qui lit la paire RSA
		// de l'installation ; le banc ne lit de la clé que son créateur, sa structure et son état
		$eAccessToken = new \api\AccessToken([
			'tokenId' => str_pad(bin2hex(random_bytes(16)), 128, '0'),
			'client' => \api\ClientLib::getPersonalClient(),
			'user' => $eUser,
			'reference' => $structure,
			'name' => 'Banc',
			'scopes' => ['general:read', 'shop:read', 'production:read'],
			'expiryDateTime' => '2099-12-31 00:00:00',
			'revoked' => FALSE,
		]);

		\api\AccessToken::model()->insert($eAccessToken);

		return $eAccessToken;

	}

	/** Une application tierce que le témoin a autorisée sur F1, désignée par son client et par le témoin. */
	private function createClientApplication(): \api\Client {

		$eClient = new \api\Client([
			'clientId' => 'banc-'.bin2hex(random_bytes(8)),
			'name' => 'Banc',
			'secret' => bin2hex(random_bytes(16)),
			'redirectUris' => ['https://example.org/callback'],
			'isConfidential' => TRUE,
			'isPersonal' => FALSE,
			'isOfficial' => FALSE,
		]);

		// Écriture directe, comme le jeton qui suit : un client et son autorisation naissent du parcours OAuth, que
		// le banc ne joue pas ; la page ne lit que le client, la personne et la structure du jeton
		\api\Client::model()->insert($eClient);

		$eAccessToken = new \api\AccessToken([
			'tokenId' => str_pad(bin2hex(random_bytes(16)), 128, '0'),
			'client' => $eClient,
			'user' => $this->eUserWitness,
			'reference' => FixtureLib::F1,
			'name' => 'Banc',
			'scopes' => ['general:read'],
			'expiryDateTime' => '2099-12-31 00:00:00',
			'revoked' => FALSE,
		]);

		\api\AccessToken::model()->insert($eAccessToken);

		return $eClient;

	}

	/** Une ligne de l'historique des appels de F1. */
	private function createLog(): \api\Log {

		// Écriture directe : l'historique ne s'écrit que par l'API, à chaque appel
		$eLog = new \api\Log([
			'token' => $this->createAccessTokenWitness(),
			'reference' => FixtureLib::F1,
			'requestMethod' => \api\Log::GET,
			'requestUrl' => '/api/banc',
			'requestHeaders' => [],
			'route' => 'banc',
			'responseBody' => [],
			'responseStatusCode' => 200,
			'time' => 0.1,
			'status' => \api\Log::SUCCESS,
		]);

		\api\Log::model()->insert($eLog);

		return $eLog;

	}

	/** Un abonnement de F1 dans l'état demandé, sous une clé du témoin, sans défi en cours : le geste que l'état ouvre. */
	private function createWebhook(string $status, ?string $disabledReason = NULL): \api\Webhook {

		// Écriture directe : `issue()` tirerait un défi et la tâche qui l'envoie, dont le plafond horaire arrêterait
		// le décor, et n'ouvre que l'attente ; le banc pose l'état d'où part chaque geste
		$eWebhook = new \api\Webhook([
			'reference' => FixtureLib::F1,
			'token' => $this->createAccessTokenWitness(),
			'url' => 'https://93.184.215.14/hook',
			'version' => \api\ApiSetting::getVersionLatest(),
			'types' => ['shop.sale.received'],
			'secret' => \api\ApiSetting::encryptWebhookSecret(\api\WebhookSignatureLib::SECRET_PREFIX.base64_encode(random_bytes(\api\WebhookSignatureLib::SECRET_SIZE))),
			'status' => $status,
			'statusAt' => \Clock::datetime(),
			'disabledReason' => $disabledReason,
			'createdBy' => $this->eUserWitness,
		]);

		\api\Webhook::model()->insert($eWebhook);

		return $eWebhook;

	}

	/** Un envoi d'événement d'un abonnement actif de F1, en échec après tous ses essais, que le témoin renvoie. */
	private function createWebhookDeliveryFailed(): \api\WebhookDelivery {

		// Écriture directe : un envoi ne naît que d'un événement que la file a joué jusqu'au bout de ses essais
		$eWebhookDelivery = new \api\WebhookDelivery([
			'webhook' => $this->createWebhook(\api\Webhook::ACTIVE),
			'event' => new \api\WebhookEvent(),
			'reference' => FixtureLib::F1,
			'kind' => \api\WebhookDelivery::EVENT,
			'messageId' => bin2hex(random_bytes(16)),
			'status' => \api\WebhookDelivery::FAILED,
			'tries' => \api\WebhookDeliveryLib::TRIES,
			'code' => 500,
		]);

		\api\WebhookDelivery::model()->insert($eWebhookDelivery);

		return $eWebhookDelivery;

	}

	private function getConfigurationHistory(Structure $eStructure): array {

		return ConfigurationHistory::model()
			->select(['field', 'value', 'effectiveAt', 'overwrittenBy', 'createdAt'])
			->whereStructure($eStructure)
			->sort(['field' => SORT_ASC, 'effectiveAt' => SORT_ASC, 'createdAt' => SORT_ASC])
			->getCollection()
			->getArrayCopy();

	}

	/** Une invitation d'équipe de F1, en attente, à une adresse qui ne reçoit rien. */
	private function createInvite(Structure $eStructure = new Structure(['id' => FixtureLib::F1])): Invite {

		$eStructure = StructureLib::getById($eStructure['id']);

		$eInvite = new Invite([
			'structure' => $eStructure,
			'type' => Invite::MEMBER,
			'email' => 'banc.'.uniqid().'@example.org',
			'memberRole' => RoleLib::getOne($eStructure, 'admin'),
			'memberSection' => new Section(),
			'member' => new Member(),
			'limit' => 1,
			'expiresAt' => NULL,
			'sendMail' => FALSE,
		]);

		// Sans build() : il jugerait l'adresse et le rôle saisis, que le banc fixe à des valeurs valides
		InviteLib::create($eInvite);

		return $eInvite;

	}

	/** Un atelier de F1, d'une sorte que la ferme n'a pas encore. */
	private function createProduction(): Production {

		$eStructure = StructureLib::getById(FixtureLib::F1);
		$used = ProductionLib::getByStructure($eStructure)->getColumn('fqn');

		$eProduction = new Production([
			'structure' => $eStructure,
			'fqn' => array_values(array_diff(Production::getAll(), $used))[0],
			'organic' => Production::NO,
		]);

		// Sans build() : il jugerait les champs de l'atelier, que le banc fixe
		ProductionLib::create($eProduction);

		return $eProduction;

	}

	/** L'enquête de F1, relue quand la ferme y a déjà répondu, une par structure. */
	private function createSurvey(): Survey {

		$eStructure = StructureLib::getById(FixtureLib::F1);
		$eSurvey = SurveyLib::getByStructure($eStructure);

		if($eSurvey->notEmpty()) {
			return $eSurvey;
		}

		$eSurvey = new Survey([
			'structure' => $eStructure,
			'production' => Survey::DAILY,
			'commercialisation' => Survey::DAILY,
			'accounting' => Survey::DAILY,
			'missing' => [],
		]);

		// Sans build() : il jugerait les réponses, que le banc fixe
		SurveyLib::create($eSurvey);

		return $eSurvey;

	}

	/** Un sous-groupe ouvert de G7, que le témoin administre. */
	private function createSection(): Section {

		$eSection = new Section([
			'structure' => $this->createStructureNetwork(),
			// Unique dans le groupe (`structure.yml`)
			'name' => 'Banc '.substr(uniqid(), -8),
			'users' => [],
		]);

		// Sans build() : il jugerait le nom saisi, que le banc fixe à une valeur valide
		SectionLib::create($eSection);

		return $eSection;

	}

	/** Une personne sans compte de la structure, F1 par défaut, rendue par son compte, que les gestes de l'équipe désignent par `user`. */
	private function createGhost(Structure $eStructure = new Structure(['id' => FixtureLib::F1])): \user\User {

		$eUser = MemberLib::getNewGhostUser()->merge([
			'firstName' => 'Banc',
			'lastName' => uniqid(),
		]);

		// Sans build() : un nom que rien ne refuse, comme le pose le panneau de création
		MemberLib::createGhostUser(StructureLib::getById($eStructure['id']), $eUser);

		return $eUser;

	}

}
?>
