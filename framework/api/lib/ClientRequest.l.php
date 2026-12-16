<?php
namespace api;

class ClientRequestLib extends ClientRequestCrud {

	/* Chaque demande écrit à l'équipe, par e-mail et sur Discord : un plafond par compte, pour que le formulaire
	   ne serve pas à l'inonder. */
	const WINDOW_THROTTLE = 86400;
	const LIMIT_THROTTLE_USER = 3;

	/* Les formations ne s'ouvrent pas encore aux applications : seule l'équipe peut les demander, pour les éprouver. */
	const DOMAINS_ADMIN = ['learning'];

	#[\Override]
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['organization', 'appName', 'description', 'website', 'privacyUrl', 'redirectUris', 'cClientRequestScope'];
	}

	#[\Override]
	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return [];
	}

	/**
	 * Les usages qu'un client OAuth peut demander, rangés sous leur domaine, avec les droits que chacun admet,
	 * dans l'ordre de `ApiSetting::OAUTH_SCOPE_NAMES`. Un domaine de `DOMAINS_ADMIN` n'est proposé qu'à l'équipe.
	 *
	 * @return array<string, array<string, string[]>>
	 */
	public static function getUsagesByDomain(\user\User $eUser): array {

		$usagesByDomain = [];

		foreach(ApiSetting::OAUTH_SCOPE_NAMES as $name) {

			if(self::acceptName($eUser, $name) === FALSE) {
				continue;
			}

			[$usage, $right] = explode(':', $name);
			$usagesByDomain[strtok($usage, '.')][$usage][] = $right;

		}

		return $usagesByDomain;

	}

	/**
	 * Les usages de la demande, rangés comme `getUsagesByDomain()`, chacun avec les droits que l'équipe peut garder
	 * à l'accord : la lecture, et l'écriture quand elle est demandée.
	 *
	 * @return array<string, array<string, string[]>>
	 */
	public static function getUsagesRequested(ClientRequest $e): array {

		$namesRequested = self::getNamesRequested($e);

		$usagesByDomain = [];

		foreach(ApiSetting::OAUTH_SCOPE_NAMES as $name) {

			if(in_array($name, $namesRequested, TRUE) === FALSE) {
				continue;
			}

			[$usage, $right] = explode(':', $name);
			$usagesByDomain[strtok($usage, '.')][$usage][] = $right;

		}

		return $usagesByDomain;

	}

	public static function acceptName(\user\User $eUser, string $name): bool {

		return (
			in_array(strtok($name, '.'), self::DOMAINS_ADMIN, TRUE) === FALSE or
			$eUser->isSuper()
		);

	}

	/**
	 * Les demandes du compte, la plus récente en tête, chacune avec son fil et le nombre de ses messages non lus.
	 * Une demande accordée porte son client_id et les droits de son client, qui sont les droits accordés :
	 * l'équipe peut en retirer à l'accord. Les autres portent les droits demandés.
	 */
	public static function getByUser(\user\User $eUser): \Collection {

		$select = ClientRequest::getSelection();
		$select['client'] = ['clientId', 'cScope' => ClientScopeLib::delegateByClient()];
		$select['cClientRequestScope'] = ClientRequestScopeLib::delegateByRequest();
		$select['cClientRequestMessage'] = ClientRequestMessageLib::delegateByRequest();

		$cClientRequest = ClientRequest::model()
			->select($select)
			->whereUser($eUser)
			->sort(['id' => SORT_DESC])
			->getCollection(index: 'id');

		foreach($cClientRequest as $eClientRequest) {

			ClientRequestMessageLib::fillUnread($eClientRequest, $eClientRequest['cClientRequestMessage'], ClientRequestMessage::REQUESTER);

			$eClientRequest['unread'] = $eClientRequest['cClientRequestMessage']->find(fn(ClientRequestMessage $eClientRequestMessage) => $eClientRequestMessage['unread'])->count();

			if($eClientRequest['client']->notEmpty()) {
				$eClientRequest['rightsByDomain'] = self::getRightsByDomain($eClientRequest['client']['cScope']);
			} else {
				$eClientRequest['rightsByDomain'] = self::getRightsByDomain($eClientRequest['cClientRequestScope']->getColumnCollection('scope'));
			}

		}

		return $cClientRequest;

	}

	/**
	 * Le nombre de demandes du compte par état, pour l'entrée de Mon compte. Un état sans demande est absent.
	 *
	 * @return array<string, int>
	 */
	public static function countByUser(\user\User $eUser): array {

		$cClientRequest = ClientRequest::model()
			->select(['status', 'count' => new \Sql('COUNT(*)', 'int')])
			->whereUser($eUser)
			->group('status')
			->getCollection();

		$counts = [];

		foreach($cClientRequest as $eClientRequest) {
			$counts[$eClientRequest['status']] = $eClientRequest['count'];
		}

		return $counts;

	}

	/**
	 * Des droits rangés par domaine, au niveau le plus haut de chaque usage, dans l'ordre de
	 * `ApiSetting::OAUTH_SCOPE_NAMES`. Un domaine qui compte peu d'usages se montre déplié.
	 *
	 * @return array<string, array{usages: array<string, string>, writes: int, open: bool}>
	 */
	public static function getRightsByDomain(\Collection $cScope): array {

		// Un client d'avant le renommage des justificatifs les range sous leur domaine d'aujourd'hui
		$names = ApiSetting::getNamesRenamed($cScope->getColumn('name'));

		$rights = [];

		foreach(array_merge(ApiSetting::OAUTH_SCOPE_NAMES, $names) as $name) {

			if(in_array($name, $names, TRUE) === FALSE) {
				continue;
			}

			[$usage, $right] = explode(':', $name);

			if(($rights[$usage] ?? NULL) !== 'write') {
				$rights[$usage] = $right;
			}

		}

		$rightsByDomain = [];

		foreach($rights as $usage => $right) {
			$rightsByDomain[strtok($usage, '.')]['usages'][$usage] = $right;
		}

		foreach($rightsByDomain as $domain => $domainRights) {
			$rightsByDomain[$domain]['writes'] = count(array_filter($domainRights['usages'], fn(string $right) => $right === 'write'));
			$rightsByDomain[$domain]['open'] = (count($domainRights['usages']) < ApiSetting::CONSENT_OPEN_LIMIT);
		}

		return $rightsByDomain;

	}

	/**
	 * La raison donnée pour chaque usage demandé. Le formulaire en demande une par usage, que l'usage soit
	 * demandé en lecture ou en écriture.
	 *
	 * @return array<string, string>
	 */
	public static function getReasonsByUsage(\Collection $cClientRequestScope): array {

		$reasons = [];

		foreach($cClientRequestScope as $eClientRequestScope) {
			$reasons[strtok($eClientRequestScope['scope']['name'], ':')] = $eClientRequestScope['reason'];
		}

		return $reasons;

	}

	/**
	 * Le compte avance à chaque demande qui a passé `build()`, et se juge sur la valeur que rend l'incrément :
	 * deux envois simultanés qui liraient le compteur avant de l'incrémenter passeraient sur la même valeur.
	 */
	public static function checkThrottle(\user\User $eUser): bool {
		return (\user\ThrottleLib::increment('api-request-user', (string)$eUser['id'], self::WINDOW_THROTTLE) <= self::LIMIT_THROTTLE_USER);
	}

	#[\Override]
	public static function create(ClientRequest $e): void {

		$e->expects(['user', 'cClientRequestScope']);

		if(self::checkThrottle($e['user']) === FALSE) {
			ClientRequest::fail('throttled');
			return;
		}

		$e['status'] = ClientRequest::WAITING;

		ClientRequest::model()->beginTransaction();

		parent::create($e);

		foreach($e['cClientRequestScope'] as $eClientRequestScope) {
			$eClientRequestScope['request'] = $e;
			ClientRequestScopeLib::create($eClientRequestScope);
		}

		ClientRequest::model()->commit();

		self::notifyTeam($e);

	}

	/**
	 * Les applications actives que l'équipe a déjà accordées au compte, parmi lesquelles elle choisit, à l'accord,
	 * celle que la nouvelle remplace. Le lien entre deux applications du même compte n'est écrit nulle part : seule
	 * l'équipe le connaît.
	 */
	public static function getClientsByUser(\user\User $eUser): \Collection {

		return Client::model()
			->select(Client::getSelection())
			->whereId('IN', ClientRequest::model()
				->select('client')
				->whereUser($eUser)
				->whereStatus(ClientRequest::ACCEPTED)
				->getSql())
			->whereStatus(Client::ACTIVE)
			->sort(['createdAt' => SORT_DESC])
			->getCollection(index: 'id');

	}

	/**
	 * L'application que l'accord désactive, relue dans celles du demandeur : un id hors de cette liste est refusé,
	 * il ne vaut pas « aucune ».
	 */
	public static function getClientPrevious(ClientRequest $e, ?int $clientId): Client {

		$e->expects(['user']);

		if($clientId === NULL) {
			return new Client();
		}

		$cClient = self::getClientsByUser($e['user']);

		if(
			$cClient->offsetExists($clientId) === FALSE or
			$cClient[$clientId]->acceptDisable() === FALSE
		) {
			ClientRequest::fail('clientPrevious.check');
			return new Client();
		}

		return $cClient[$clientId];

	}

	/**
	 * L'hôte du site web auquel se comparent les adresses de retour : `www.` retiré, pour qu'un sous-domaine du
	 * site ne soit pas pris pour un domaine étranger.
	 */
	public static function getSiteHost(ClientRequest $e): string {

		$e->expects(['website']);

		$siteHost = strtolower(parse_url($e['website'], PHP_URL_HOST));

		if(str_starts_with($siteHost, 'www.')) {
			$siteHost = substr($siteHost, strlen('www.'));
		}

		return $siteHost;

	}

	/**
	 * Les adresses de retour qui ne sont pas sur le domaine du site : le même hôte, ou un de ses sous-domaines,
	 * sur une frontière de label pour que `autre-site.fr` ne passe pas pour `site.fr`. Le port ne compte pas, la
	 * boucle locale non plus. La règle ne fait qu'alerter l'équipe : un hébergeur peut porter l'application ailleurs.
	 *
	 * @return string[]
	 */
	public static function getRedirectUrisForeign(ClientRequest $e): array {

		$e->expects(['website', 'redirectUris']);

		$siteHost = self::getSiteHost($e);

		return array_values(array_filter($e['redirectUris'], function(string $redirectUri) use($siteHost): bool {

			$host = strtolower(parse_url($redirectUri, PHP_URL_HOST));

			if(in_array($host, ['127.0.0.1', '[::1]'], TRUE)) {
				return FALSE;
			}

			return (
				$host !== $siteHost and
				str_ends_with($host, '.'.$siteHost) === FALSE
			);

		}));

	}

	/**
	 * Les droits demandés, avec la lecture que donne chaque écriture : l'équipe en retire à l'accord, elle n'en
	 * ajoute pas.
	 *
	 * @return string[]
	 */
	public static function getNamesRequested(ClientRequest $e): array {

		$e->expects(['cClientRequestScope']);

		return ScopeLib::getNamesWithRead($e['cClientRequestScope']->getColumnCollection('scope')->getColumn('name'));

	}

	/**
	 * La demande relue sous verrou, dans la transaction de la décision : deux membres de l'équipe qui décident
	 * ensemble ont tous deux lu une demande en attente. Le second trouve la demande décidée et n'écrit rien.
	 */
	private static function lockWaiting(ClientRequest $e): bool {

		$eClientRequestLocked = ClientRequest::model()
			->select(['status'])
			->whereId($e['id'])
			->option('for-update')
			->get();

		return $eClientRequestLocked->acceptDecide();

	}

	/**
	 * L'accord crée l'application avec les droits que l'équipe a gardés, désactive celle qu'elle remplace, qui perd
	 * ses accès pour que chaque structure autorise la nouvelle, puis écrit le message de l'équipe. L'e-mail du
	 * message ne part pas : celui de l'accord le cite.
	 */
	public static function accept(ClientRequest $e, Client $eClient, Client $eClientPrevious, ClientRequestMessage $eClientRequestMessage): void {

		$e->expects(['id', 'user']);
		$eClient->expects(['cScope']);

		$namesRequested = self::getNamesRequested($e);

		foreach($eClient['cScope'] as $eScope) {
			if(in_array($eScope['name'], $namesRequested, TRUE) === FALSE) {
				Client::fail('cScope.requested');
				return;
			}
		}

		ClientRequest::model()->beginTransaction();

		// `rollBack()` vide toute la pile des transactions (`ModuleModel::rollBack()`) : rien n'est encore écrit,
		// la transaction se referme par `commit()`, qui lève le verrou.
		if(self::lockWaiting($e) === FALSE) {
			ClientRequest::model()->commit();
			ClientRequest::fail('decided');
			return;
		}

		ClientLib::create($eClient);

		if($eClientPrevious->notEmpty()) {
			ClientLib::disable($eClientPrevious);
		}

		if($eClientRequestMessage->notEmpty()) {
			ClientRequestMessageLib::create($eClientRequestMessage, notify: FALSE);
		}

		$e['client'] = $eClient;
		$e['status'] = ClientRequest::ACCEPTED;
		$e['statusBy'] = \user\ConnectionLib::getOnline();
		$e['statusAt'] = new \Sql('NOW()');

		self::update($e, ['client', 'status', 'statusBy', 'statusAt']);

		ClientRequest::model()->commit();

		$eClientRequest = self::getById($e['id'], self::getSelectionDecided());
		$eClientRequest['rightsGranted'] = self::getRightsByDomain($eClientRequest['client']['cScope']);
		$eClientRequest['rightsRequested'] = self::getRightsByDomain($eClientRequest['cClientRequestScope']->getColumnCollection('scope'));

		ApiSetting::mail($eClientRequest['user']['email'], new ClientRequestUi()->getAcceptedMail($eClientRequest, $eClientRequestMessage));

	}

	/**
	 * Le refus écrit son motif dans les échanges, et l'e-mail du refus le cite.
	 */
	public static function refuse(ClientRequest $e, ClientRequestMessage $eClientRequestMessage): void {

		$e->expects(['id']);
		$eClientRequestMessage->expects(['content']);

		ClientRequest::model()->beginTransaction();

		// Comme à l'accord, la transaction se referme sans rien avoir écrit.
		if(self::lockWaiting($e) === FALSE) {
			ClientRequest::model()->commit();
			ClientRequest::fail('decided');
			return;
		}

		ClientRequestMessageLib::create($eClientRequestMessage, notify: FALSE);

		$e['status'] = ClientRequest::REFUSED;
		$e['statusBy'] = \user\ConnectionLib::getOnline();
		$e['statusAt'] = new \Sql('NOW()');

		self::update($e, ['status', 'statusBy', 'statusAt']);

		ClientRequest::model()->commit();

		$eClientRequest = self::getById($e['id'], self::getSelectionDecided());

		ApiSetting::mail($eClientRequest['user']['email'], new ClientRequestUi()->getRefusedMail($eClientRequest, $eClientRequestMessage));

	}

	/**
	 * La demande telle que l'e-mail de la décision la lit, après l'écriture : l'adresse du compte, et les droits du
	 * client créé, qui sont les droits accordés.
	 */
	private static function getSelectionDecided(): array {

		$select = ClientRequest::getSelection();
		$select['user'] = ['email'];
		$select['client'] = ['clientId', 'cScope' => ClientScopeLib::delegateByClient()];
		$select['cClientRequestScope'] = ClientRequestScopeLib::delegateByRequest();

		return $select;

	}

	/**
	 * Ce que l'écran d'autorisation dit de l'application, quand elle vient d'une demande : jamais le nom ni
	 * l'adresse du demandeur, que la structure qui autorise n'a pas à lire.
	 */
	public static function getByClientId(string $clientId): ClientRequest {

		return ClientRequest::model()
			->select(['organization', 'website', 'privacyUrl'])
			->whereClient('IN', Client::model()
				->select('id')
				->whereClientId($clientId)
				->getSql())
			->get();

	}

	private static function notifyTeam(ClientRequest $e): void {

		$ui = new ClientRequestUi();

		ApiSetting::mailTeam($ui->getTeamMail($e));
		ApiSetting::notifyDiscord($ui->getTeamDiscord($e));

	}

	/**
	 * Le non-lu de l'équipe, en une seule définition, que lisent le tri, le fond de la ligne et les compteurs.
	 * L'équipe n'a rien lu d'une demande qu'elle n'a jamais ouverte. Dates à la seconde : un message de la
	 * seconde de la lecture reste non lu jusqu'à la suivante, plutôt que lu pour toujours.
	 */
	private static function getTeamUnreadSql(): \Sql {
		return new \Sql('(m1.teamReadAt IS NULL OR COALESCE(m1.requesterSentAt, m1.createdAt) >= m1.teamReadAt)', 'bool');
	}

	public static function getSelectionRead(): array {

		$select = ClientRequest::getSelection();
		$select['user'] = ['firstName', 'lastName', 'email', 'vignette'];
		$select['client'] = ['name', 'clientId', 'status'];
		$select['cClientRequestScope'] = ClientRequestScopeLib::delegateByRequest();
		$select['teamUnread'] = self::getTeamUnreadSql();

		return $select;

	}

	/**
	 * Les demandes, pour l'équipe, les refusées seulement sur demande : celles en attente en tête, puis celles qu'elle n'a pas lues, puis
	 * les plus récentes. Chacune porte le côté et la date de son dernier échange, le demandeur l'emportant à
	 * la même seconde, puisque c'est lui qui attend une lecture.
	 */
	public static function getForAdmin(bool $withRefused): \Collection {

		$cClientRequest = ClientRequest::model()
			->select(ClientRequest::getSelection() + [
				'user' => ['firstName', 'lastName', 'vignette'],
				'teamUnread' => self::getTeamUnreadSql(),
			])
			->whereStatus('!=', ClientRequest::REFUSED, if: $withRefused === FALSE)
			// Une demande en attente n'a pas de date de décision : `statusAt` ne départage que les décidées, et les
			// non lues ne remontent que parmi celles qui attendent.
			->sort(new \Sql('m1.status = \''.ClientRequest::WAITING.'\' DESC, m1.statusAt DESC, teamUnread DESC, m1.id DESC'))
			->getCollection(index: 'id');

		foreach($cClientRequest as $eClientRequest) {

			[$eClientRequest['lastSide'], $eClientRequest['lastAt']] = self::getLast($eClientRequest);

		}

		return $cClientRequest;

	}

	/**
	 * Les demandes qui attendent une décision de l'équipe, pour le compteur de la navigation de l'admin.
	 */
	public static function countWaiting(): int {

		return ClientRequest::model()
			->whereStatus(ClientRequest::WAITING)
			->count();

	}

	/**
	 * @return array{0: ?string, 1: ?string}
	 */
	private static function getLast(ClientRequest $eClientRequest): array {

		if($eClientRequest['requesterSentAt'] === NULL and $eClientRequest['teamSentAt'] === NULL) {
			return [NULL, NULL];
		}

		if($eClientRequest['teamSentAt'] === NULL or ($eClientRequest['requesterSentAt'] !== NULL and $eClientRequest['requesterSentAt'] >= $eClientRequest['teamSentAt'])) {
			return [ClientRequestMessage::REQUESTER, $eClientRequest['requesterSentAt']];
		}

		return [ClientRequestMessage::TEAM, $eClientRequest['teamSentAt']];

	}

	/**
	 * Les demandes du compte qui portent un message de l'équipe qu'il n'a pas lu, pour l'entrée de Mon compte.
	 */
	public static function countUnreadByUser(\user\User $eUser): int {

		return ClientRequest::model()
			->whereUser($eUser)
			->where('m1.teamSentAt IS NOT NULL')
			->where('m1.requesterReadAt IS NULL OR m1.teamSentAt >= m1.requesterReadAt')
			->count();

	}

}
?>
