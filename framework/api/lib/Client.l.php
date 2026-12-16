<?php
namespace api;

class ClientLib extends ClientCrud {

	#[\Override]
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['name', 'redirectUris', 'cScope'];
	}

	#[\Override]
	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['cScope'];
	}

	public static function getAll(): \Collection {

		return Client::model()
			->select(Client::getSelection() + [
				'cScope' => ClientScopeLib::delegateByClient(),
			])
			// Un client enregistré seul (RFC 7591) naît à chaque connexion d'un agent : la liste de l'équipe ne
			// garde que les applications qu'elle a créées
			->whereIsDynamic(FALSE)
			->sort(['createdAt' => SORT_DESC])
			->getCollection();

	}

	// Client réservé qui porte les clés API personnelles (hors flux OAuth authorize/PKCE)
	public static function getPersonalClient(): Client {

		return Client::model()
			->select(Client::getSelection())
			->whereClientId(ApiSetting::PERSONAL_CLIENT_ID)
			->get();

	}

	/**
	 * Pose ce qu'une clé personnelle attend, sans rien écraser : le client réservé, les scopes de
	 * `PERSONAL_SCOPE_NAMES` qui lui sont rattachés, ceux d'`OAUTH_SCOPE_NAMES` que le formulaire des clients OAuth
	 * propose, et les anciens noms de `SCOPE_NAMES_RENAMED`, qu'un jeton émis sous l'un d'eux relit à son
	 * renouvellement. Ni les uns ni les autres ne sont rattachés au client réservé. Joué par le script de
	 * configuration de l'API et par le décor des tests, qui monte une installation sans ce script.
	 *
	 * @return string[] Une ligne par écriture, vide quand tout est en place
	 */
	public static function ensurePersonalClient(): array {

		$writes = [];

		Client::model()->beginTransaction();

		$eClient = self::getPersonalClient();

		if($eClient->empty()) {

			$eClient = new Client([
				'clientId' => ApiSetting::PERSONAL_CLIENT_ID,
				'name' => 'Clé API personnelle',
				'redirectUris' => [ApiSetting::PERSONAL_CLIENT_ID], // non utilisé : ce client ne passe jamais par /api/oauth/authorize
				'isConfidential' => TRUE,
				'isPersonal' => TRUE,
			]);

			// Pas `self::create()`, qui tire l'identifiant au hasard et ne pose jamais `isPersonal` : ce client porte
			// l'identifiant réservé, et aucun formulaire ne le saisit, d'où l'absence de `build()`
			ClientCrud::create($eClient);

			$writes[] = 'client créé : '.$eClient['clientId'];

		}

		foreach(self::getScopeNamesMissing() as $name) {
			ScopeCrud::create(new Scope(['name' => $name]));
			$writes[] = 'scope créé : '.$name;
		}

		foreach(self::getPersonalScopesMissing($eClient) as $eScope) {
			ClientScopeCrud::create(new ClientScope(['client' => $eClient, 'scope' => $eScope]));
			$writes[] = 'scope rattaché au client réservé : '.$eScope['name'];
		}

		Client::model()->commit();

		return $writes;

	}

	/**
	 * Ce qui manque à `ensurePersonalClient()`, sans rien écrire.
	 *
	 * @return string[] Une ligne par manque, vide quand tout est en place
	 */
	public static function checkPersonalClient(): array {

		$eClient = self::getPersonalClient();

		$gaps = array_map(fn(string $name) => 'le scope '.$name.' n\'existe pas', self::getScopeNamesMissing());

		if($eClient->empty()) {
			array_unshift($gaps, 'le client réservé aux clés personnelles ('.ApiSetting::PERSONAL_CLIENT_ID.') n\'existe pas');
			return $gaps;
		}

		foreach(self::getPersonalScopesMissing($eClient) as $eScope) {
			$gaps[] = 'le scope '.$eScope['name'].' n\'est pas rattaché au client réservé';
		}

		return $gaps;

	}

	/**
	 * @return string[]
	 */
	private static function getScopeNamesMissing(): array {

		$names = array_merge(ApiSetting::PERSONAL_SCOPE_NAMES, ApiSetting::OAUTH_SCOPE_NAMES, array_keys(ApiSetting::SCOPE_NAMES_RENAMED));

		$existingNames = Scope::model()
			->select(['name'])
			->whereName('IN', $names)
			->getCollection()
			->getColumn('name');

		return array_values(array_diff($names, $existingNames));

	}

	/**
	 * Les scopes de `PERSONAL_SCOPE_NAMES` qui existent sans être rattachés au client réservé.
	 */
	private static function getPersonalScopesMissing(Client $eClient): \Collection {

		$existingScopeIds = ClientScopeLib::getScopesByClient($eClient)->getIds();

		return Scope::model()
			->select(Scope::getSelection())
			->whereName('IN', ApiSetting::PERSONAL_SCOPE_NAMES)
			->whereId('NOT IN', $existingScopeIds, if: $existingScopeIds !== [])
			->getCollection();

	}

	/**
	 * Sans filtre de statut : le jeton d'un client désactivé se révoque encore, et la délivrance n'atteint
	 * ce client qu'après `ClientRepositoryLib`, qui ne rend que les clients actifs.
	 */
	public static function getByClientId(string $clientId): Client {

		return Client::model()
			->select(Client::getSelection())
			->whereClientId($clientId)
			->get();

	}

	/**
	 * Les applications que le filtre des journaux propose : celles que l'équipe a créées, puis les agents enregistrés
	 * seuls (RFC 7591) une fois par nom, chaque connexion d'un agent naissant sous son propre client. Un nom d'agent
	 * se représente par son premier client, que `LogLib::getList()` étend à tous les clients dynamiques du même nom.
	 * Ce nom, chaque client le déclare lui-même : il regroupe ce qui se présente ainsi, sans prouver de quel agent il vient.
	 */
	public static function getThirdParty(): \Collection {

		$cClient = Client::model()
			->select(['id', 'name', 'isDynamic'])
			->whereIsPersonal(FALSE)
			->whereIsDynamic(FALSE)
			->sort(['name' => SORT_ASC])
			->getCollection(index: 'id');

		$cClientDynamic = Client::model()
			->select(['id' => new \Sql('MIN(id)', 'int'), 'name', 'isDynamic' => new \Sql('1', 'bool')])
			->whereIsDynamic(TRUE)
			->group('name')
			->sort(['name' => SORT_ASC])
			->getCollection(index: 'id');

		foreach($cClientDynamic as $eClient) {
			$cClient[$eClient['id']] = $eClient;
		}

		return $cClient;

	}

	#[\Override]
	public static function create(Client $e): void {

		$e->expects(['name', 'redirectUris', 'cScope']);

		// L'identifiant circule en clair dans chaque URL d'autorisation : tiré au hasard, il ne dit
		// rien des autres applications et ne se devine pas depuis le nom.
		$e['clientId'] = bin2hex(random_bytes(16));
		$e['isConfidential'] = FALSE;
		$e['isPersonal'] = FALSE;
		// L'application officielle naît d'un script de configuration, jamais d'ici : un enregistrement (RFC 7591) qui
		// se dirait officiel passerait sans consentement
		$e['isOfficial'] = FALSE;
		$e['status'] = Client::ACTIVE;

		Client::model()->beginTransaction();

		parent::create($e);

		foreach($e['cScope'] as $eScope) {
			ClientScopeLib::create(new ClientScope([
				'client' => $e,
				'scope' => $eScope,
			]));
		}

		Client::model()->commit();

	}

	/**
	 * `cScope` n'est pas une colonne : il s'écrit dans `ClientScope`, et seul le reste des propriétés va à
	 * la table du client.
	 */
	#[\Override]
	public static function update(Client $e, array $properties): void {

		Client::model()->beginTransaction();

		if(in_array('cScope', $properties, TRUE)) {
			ClientScopeLib::synchronizeByClient($e);
		}

		$propertiesColumn = array_values(array_diff($properties, ['cScope']));

		if($propertiesColumn !== []) {
			parent::update($e, $propertiesColumn);
		}

		Client::model()->commit();

	}

	public static function disable(Client $e): void {

		$e->expects(['id', 'isPersonal', 'status']);

		Client::model()->beginTransaction();

		$e['status'] = Client::DISABLED;
		parent::update($e, ['status']);

		AccessTokenLib::revokeByClient($e);

		Client::model()->commit();

	}

	/**
	 * Un client enregistré seul (RFC 7591) qui n'a reçu aucun jeton un jour après son enregistrement : l'agent
	 * s'enregistre juste avant de demander l'autorisation, dont le code ne vit qu'une minute
	 * (`ServerLib::getAuthCodeGrant()`), et l'enregistrement, ouvert à tout l'internet, crée un client à chaque
	 * nouvelle connexion d'un agent. Un client qui a reçu un jeton reste.
	 */
	public static function cleanDynamic(): void {

		$clientIds = Client::model()
			->select(['id'])
			->whereIsDynamic(TRUE)
			->whereCreatedAt('<', date('Y-m-d H:i:s', \Clock::shift('-1 day')))
			->where('NOT '.new AccessTokenModel()->whereClient(new \Sql('m1.id'))->existsSql())
			->getCollection()
			->getIds();

		if($clientIds === []) {
			return;
		}

		// Des suppressions de masse : chaque table se vide en une requête sur la liste des clients
		AuthCode::model()
			->whereClient('IN', $clientIds)
			->delete();

		ClientScope::model()
			->whereClient('IN', $clientIds)
			->delete();

		Client::model()
			->whereId('IN', $clientIds)
			->delete();

	}

	public static function enable(Client $e): void {

		$e->expects(['id', 'isPersonal', 'status']);

		$e['status'] = Client::ACTIVE;
		parent::update($e, ['status']);

	}

}
?>
