<?php
namespace structure;

class ApiKeyLib {

	use \Notifiable;

	/**
	 * Vrai quand les scopes déposent des justificatifs, qui partent à la lecture : `accounting.proof:write`, porté
	 * ou englobé par un domaine plus large (`ApiSetting::getNamesWithEnclosed()`), comme l'appel l'ouvre.
	 */
	public static function writesProofs(array $scopes): bool {

		return in_array('accounting.proof:write', \api\ApiSetting::getNamesWithEnclosed($scopes), TRUE);

	}

	/**
	 * Vrai quand un justificatif déposé par l'API part à la lecture sur cette structure : les justificatifs ouverts,
	 * et la lecture que l'offre ouvre, la même condition que le refus de l'API (`Proof_0_1beta::checkTos()`).
	 */
	public static function readsProofs(Structure $eStructure): bool {

		return (
			$eStructure->acceptProof() and
			$eStructure->acceptFeature(Structure::FEATURE_PROOF_READ)
		);

	}

	/**
	 * Vrai quand le connecté a encore, sur la structure, une clé non révoquée, expirée comprise, ou une application
	 * autorisée à révoquer : ce que sa page des clés lui garde sans l'offre qui ouvre l'API.
	 */
	public static function hasRevocable(Structure $eStructure): bool {

		return self::isRevocable(
			\api\AccessTokenLib::getByReference($eStructure['id']),
			\api\AccessTokenLib::getApplicationsByReference($eStructure['id'])
		);

	}

	/**
	 * Pose sur chaque application `isDynamic` et `redirectHost`, l'hôte qui a reçu son dernier code d'autorisation. Un
	 * client enregistré seul (RFC 7591) choisit son nom, qui ne prouve rien : l'écran le désigne par cet hôte, comme le
	 * consentement (`\api\AuthorizeUi::getClientName()`). Le nom des adresses que le client déclare ne suffit pas : il en
	 * déclare jusqu'à cinq, et le code part à celle que la demande nomme. Un code sans adresse est celui d'une demande
	 * qui n'en nommait pas, que league n'accepte que d'un client à une seule adresse : l'hôte est alors le sien.
	 * `redirectHost` reste NULL pour une application relue par l'équipe, et pour un client à plusieurs adresses dont
	 * aucun code ne dit laquelle a servi.
	 */
	public static function fillApplicationHosts(Structure $eStructure, \Collection $cAccessTokenApplication): void {

		if($cAccessTokenApplication->empty()) {
			return;
		}

		$clients = [];

		foreach($cAccessTokenApplication as $eAccessToken) {
			$clients[] = $eAccessToken['client']['id'];
		}

		$cClient = \api\Client::model()
			->select(['id', 'isDynamic', 'redirectUris'])
			->whereId('IN', array_values(array_unique($clients)))
			->getCollection(index: 'id');

		$clientsDynamic = $cClient->find(fn(\api\Client $eClient) => $eClient['isDynamic'])->getIds();

		$redirectUris = [];

		if($clientsDynamic !== []) {

			// Le code le plus récent de chaque couple : la lecture triée en garde le premier vu
			$cAuthCode = \api\AuthCode::model()
				->select(['client', 'user', 'redirectUri'])
				->whereReference($eStructure['id'])
				->whereClient('IN', $clientsDynamic)
				->sort(['createdAt' => SORT_DESC, 'id' => SORT_DESC])
				->getCollection();

			foreach($cAuthCode as $eAuthCode) {
				$redirectUris[$eAuthCode['client']['id'].'-'.$eAuthCode['user']['id']] ??= $eAuthCode['redirectUri'];
			}

		}

		foreach($cAccessTokenApplication as $eAccessToken) {

			$eClient = $cClient[$eAccessToken['client']['id']];

			$eAccessToken['client']['isDynamic'] = $eClient['isDynamic'];
			$eAccessToken['redirectHost'] = NULL;

			if($eClient['isDynamic'] === FALSE) {
				continue;
			}

			$redirectUri = $redirectUris[$eAccessToken['client']['id'].'-'.$eAccessToken['user']['id']] ?? '';

			if($redirectUri === '' and count($eClient['redirectUris']) === 1) {
				$redirectUri = $eClient['redirectUris'][0];
			}

			$host = parse_url($redirectUri, PHP_URL_HOST);
			$eAccessToken['redirectHost'] = is_string($host) ? $host : NULL;

		}

	}

	/**
	 * La même question sur les clés et les applications qu'une page a déjà lues. Elle se pose pour le connecté : une
	 * clé ne se révoque que par son créateur (`AccessToken::canRevoke()`), et celle d'un autre membre ne lui laisse
	 * aucun geste (décidé le 2026-11-18). Une application se révoque par qui gère la structure.
	 */
	public static function isRevocable(\Collection $cAccessToken, \Collection $cAccessTokenApplication): bool {

		return (
			$cAccessToken->find(fn(\api\AccessToken $eAccessToken) => $eAccessToken->assertRevoke())->notEmpty() or
			$cAccessTokenApplication->notEmpty()
		);

	}

	/**
	 * L'accès d'une clé ou d'un jeton à chaque domaine : `read`, `write` quand il porte aussi la lecture, ou
	 * `writeOnly`, avec les domaines que ses scopes englobent (`ApiSetting::getNamesWithEnclosed()`), qui
	 * s'ouvrent à l'appel comme les siens. Un :write emporte son :read à l'émission, pour une clé
	 * (`apiKey.p.php`) comme pour un jeton OAuth (`ScopeRepositoryLib::finalizeScopes()`), mais un jeton
	 * garde les scopes de son émission : une clé ou un jeton émis avant ce :read n'ont pas la lecture, et leur
	 * carte ne doit pas la promettre.
	 *
	 * Sans les domaines englobés, ce sont les choix qu'a faits la personne, que reprend le renouvellement :
	 * le niveau qu'un domaine englobant impose à un autre ne lui a jamais été demandé. Un ancien nom y prend
	 * celui d'aujourd'hui (`ApiSetting::SCOPE_NAMES_RENAMED`), le seul que la page propose encore.
	 */
	public static function getAccesses(\api\AccessToken $eAccessToken, bool $withEnclosed = TRUE): array {

		$eAccessToken->expects(['scopes']);

		$scopes = $withEnclosed ? \api\ApiSetting::getNamesWithEnclosed($eAccessToken['scopes']) : \api\ApiSetting::getNamesRenamed($eAccessToken['scopes']);

		// Un usage suit son domaine, comme sur le formulaire (`ApiKeyUi::getScopeGroups()`), quelle que soit sa
		// place parmi les scopes : les domaines gardent l'ordre où ils paraissent, chacun suivi de ses usages
		$rights = [];

		foreach($scopes as $scope) {

			[$domain, $right] = explode(':', $scope);

			$rights[strtok($domain, '.')][$domain][] = $right;

		}

		$accesses = [];

		foreach(array_merge(...array_values($rights)) as $domain => $rightsByDomain) {

			if(in_array('write', $rightsByDomain, TRUE) === FALSE) {
				$accesses[$domain] = 'read';
			} else if(in_array('read', $rightsByDomain, TRUE)) {
				$accesses[$domain] = 'write';
			} else {
				$accesses[$domain] = 'writeOnly';
			}

		}

		return $accesses;

	}

	/**
	 * La structure que la personne relie à une application tierce, quand l'application ne l'a pas
	 * nommée : elle ne connaît pas les structures de qui se connecte chez elle. Seules s'offrent
	 * celles que la personne peut relier, et son choix rejoue la demande avec le bon id.
	 *
	 * Une seule structure se relie sans qu'on la propose. Aucune, quand la personne en administre
	 * qui n'ont pas l'offre qui ouvre l'API : la demande se rejoue sur la première, et la porte
	 * habituelle de la page d'autorisation l'envoie vers l'offre, qui explique ce qui manque.
	 */
	public static function resolveAuthorize(\stdClass $data): void {

		$cStructure = new \Collection();

		foreach(StructureLib::getOnline() as $cStructureByType) {
			$cStructure->mergeCollection($cStructureByType, reindex: FALSE);
		}

		$cStructureManaged = $cStructure->find(fn(Structure $eStructure) => $eStructure->canManageApi() and $eStructure->acceptApi());

		foreach($cStructureManaged as $eStructure) {
			$eStructure['urlRequested'] = '/api/oauth/authorize?'.http_build_query($_GET + ['structure' => $eStructure['id']]);
		}

		$cStructureAuthorize = $cStructureManaged->find(fn(Structure $eStructure) => $eStructure->acceptFeature(Structure::FEATURE_API));

		if($cStructureAuthorize->count() === 1) {
			throw new \RedirectAction($cStructureAuthorize->first()['urlRequested'], httpStatus: StructureSentinelLib::HTTP_STATUS);
		}

		if($cStructureAuthorize->empty() and $cStructureManaged->notEmpty()) {
			throw new \RedirectAction($cStructureManaged->first()['urlRequested'], httpStatus: StructureSentinelLib::HTTP_STATUS);
		}

		$data->cStructureAuthorize = $cStructureAuthorize;

		throw new \ViewAction($data, path: 'structure/apiKey:authorize');

	}


	/**
	 * Les abonnements de la structure, et vrai quand la page des clés s'ouvre : avec l'offre qui ouvre l'API, ou
	 * sans elle tant qu'une clé ou une application reste à révoquer, ou un abonnement à suspendre ou à supprimer.
	 * La page des Intégrations et la page « Mes accès à l'API » de Construire posent la même question.
	 */
	public static function isOpen(\stdClass $data, \Collection $cAccessToken, \Collection $cAccessTokenApplication): bool {

		// L'onglet des abonnements ne parait que si un package déclare des événements à recevoir. Sans l'offre, il
		// reste tant qu'un abonnement est à suspendre ou à supprimer, quelle que soit la clé qui le porte.
		$data->webhookTypes = \api\WebhookLib::getTypes();
		$data->cWebhook = ($data->webhookTypes === []) ? new \Collection() : \api\WebhookLib::getByReference($data->eStructure['id']);
		$data->webhookTab = ($data->webhookTypes !== [] and ($data->apiClosed === FALSE or $data->cWebhook->notEmpty()));

		return (
			$data->apiClosed === FALSE or
			self::isRevocable($cAccessToken, $cAccessTokenApplication) or
			$data->webhookTab
		);

	}

	/**
	 * Ce que la page des clés montre de la structure `$data->eStructure`, une fois `isOpen()` passé : les plafonds
	 * ou l'écran fermé, l'historique, les clés, les applications, les abonnements et le bac à sable. La page des
	 * Intégrations et la page « Mes accès à l'API » de Construire le lisent de la même façon. La clé et le secret
	 * d'un abonnement se lisent dans la session sans s'y effacer : chaque route les consomme elle-même.
	 */
	public static function fillManage(\stdClass $data, \Collection $cAccessToken, \Collection $cAccessTokenApplication): void {

		if($data->apiClosed) {

			// L'affiche remplace les plafonds, que l'API n'applique plus à des appels qu'elle refuse
			$data->closedPage = \structure\StructureLib::getClosedPage($data->eStructure, 'api');
			$data->limitsReached = [];
			$data->dayLimit = NULL;

		} else {

			$data->closedPage = [];
			$data->limitsReached = \api\RateLimitLib::getLimitsReached($data->eStructure['id']);
			// Une structure sans plafond par jour reçoit `PHP_INT_MAX` du résolveur (`main/Lime.s.php`), un
			// plafond qu'elle n'atteint jamais et qui ne s'affiche pas : `NULL` le dit à l'écran.
			$dayLimit = \api\ApiSetting::getDayLimit($data->eStructure['id']);
			$data->dayLimit = ($dayLimit === PHP_INT_MAX) ? NULL : $dayLimit;

		}
		$data->logPage = GET('page', 'int');
		$data->logNumber = 50;

		list($data->cLog, $data->nLog) = \api\LogLib::getByReference($data->eStructure['id'], $data->logPage, $data->logNumber);

		$data->nLogPage = $data->nLog / $data->logNumber;

		$now = \Clock::datetime();
		$soon = date('Y-m-d H:i:s', \Clock::shift('+1 month'));

		// Un justificatif déposé par l'API engage qui a créé la clé ou autorisé l'application (`ApiData::authorized()`),
		// refusé tant qu'il n'a pas accepté les dernières CGU et CGV : seul lui peut les accepter, d'un geste qui vaut pour toutes les siennes
		$eUserOnline = \user\ConnectionLib::getOnline();
		// Le « J'accepte » (`doAcceptTos`) fait partie de ce que l'offre seule ouvre
		$tosFeature = (
			$data->apiClosed === FALSE and
			self::readsProofs($data->eStructure) and
			\user\TosLib::isPendingForFeature($eUserOnline)
		);

		// Une carte ne montre que ce que la structure peut recevoir (`Structure::getApiScopesGranted()`), aussi pour une clé
		// ou un jeton émis avant cette porte : ses scopes restent ceux du jeton signé, que `writesProofs()` relit
		$getAccesses = fn(\api\AccessToken $eAccessToken) => self::getAccesses(new \api\AccessToken([
			'scopes' => $data->eStructure->getApiScopesGranted($eAccessToken['scopes'])
		]));

		foreach($cAccessToken as $eAccessToken) {

			$eAccessToken['accesses'] = $getAccesses($eAccessToken);
			$eAccessToken['isExpired'] = ($eAccessToken['expiryDateTime'] < $now);
			$eAccessToken['expiresSoon'] = ($eAccessToken['isExpired'] === FALSE and $eAccessToken['expiryDateTime'] < $soon);

		}

		$data->cAccessToken = $cAccessToken->find(fn($eAccessToken) => $eAccessToken['revoked'] === FALSE);
		$data->cAccessTokenRevoked = $cAccessToken->find(fn($eAccessToken) => $eAccessToken['revoked'] === TRUE);

		$data->cAccessTokenApplication = $cAccessTokenApplication;

		self::fillApplicationHosts($data->eStructure, $data->cAccessTokenApplication);

		foreach($data->cAccessTokenApplication as $eAccessToken) {
			$eAccessToken['accesses'] = $getAccesses($eAccessToken);
		}

		// Un seul « J'accepte » vaut pour toutes ses clés et applications : le bloc paraît une fois, au-dessus des listes
		$writesProofs = fn(\api\AccessToken $eAccessToken) => (
			$eAccessToken['user']->is($eUserOnline) and
			self::writesProofs($eAccessToken['scopes'])
		);

		$data->tosPending = (
			$tosFeature and (
				$data->cAccessToken->find(fn($eAccessToken) => ($eAccessToken['isExpired'] === FALSE and $writesProofs($eAccessToken)))->notEmpty() or
				$data->cAccessTokenApplication->find($writesProofs)->notEmpty()
			)
		);

		if(\session\SessionLib::exists('apiKeyJwt')) {
			$data->jwt = \session\SessionLib::get('apiKeyJwt');
		} else {
			$data->jwt = NULL;
		}

		$data->webhookSecret = NULL;
		$data->webhookToken = FALSE;
		$data->eWebhook = new \api\Webhook();

		if($data->webhookTab) {

			\api\WebhookDeliveryLib::fillLastVerify($data->cWebhook);

			foreach($data->cWebhook as $eWebhook) {
				$eWebhook['address'] = \util\CrawlLib::getHostAndPath($eWebhook['url']);
			}

			$data->webhookToken = \api\AccessTokenLib::filterForWebhook($cAccessToken)->notEmpty();

			// Le secret ne se montre qu'une fois, et seulement sur la structure de l'abonnement qui l'a reçu
			if(\session\SessionLib::exists('webhookSecret')) {

				$secret = \session\SessionLib::get('webhookSecret');

				if($secret['structure'] === $data->eStructure['id']) {
					$data->webhookSecret = $secret;
				}

			}

			// Les envois d'un abonnement, que l'écran fermé ne montre plus
			$webhook = GET('webhook', '?int');

			if(
				$webhook !== NULL and
				$data->apiClosed === FALSE and
				$data->cWebhook->offsetExists($webhook)
			) {

				$data->eWebhook = $data->cWebhook[$webhook];

				$data->webhookFailed = GET('failed', 'bool');
				$data->webhookPage = GET('webhookPage', 'int');
				$data->webhookNumber = 50;

				[$data->cWebhookDelivery, $data->nWebhookDelivery] = \api\WebhookDeliveryLib::getByWebhook($data->eWebhook, $data->webhookFailed, $data->webhookPage, $data->webhookNumber);

				$data->nWebhookPage = $data->nWebhookDelivery / $data->webhookNumber;

			}

		}

		// Les onglets qu'un autre package ajoute à la page, par clé d'onglet, sur la structure et le compte que la page a
		// validés. Rien n'est envoyé ni écrit au chargement.
		$data->apiKeyTabs = array_merge(...self::notify('getApiKeyTabs', $data->eStructure, $eUserOnline));

		// La clé qui vient d'être créée se montre dans son onglet, quel que soit celui qu'on avait laissé, et le
		// secret d'un abonnement dans le sien
		if($data->jwt !== NULL) {
			$data->tab = 'keys';
		} else if($data->webhookSecret !== NULL or $data->eWebhook->notEmpty()) {
			$data->tab = 'webhooks';
		} else {
			$data->tab = GET('tab', array_merge(['keys', 'applications', 'history'], $data->webhookTab ? ['webhooks'] : [], array_keys($data->apiKeyTabs)));
		}

	}

}
?>
