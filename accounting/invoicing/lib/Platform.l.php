<?php
namespace invoicing;

/**
 * La plateforme agréée par laquelle passent les factures électroniques.
 *
 * invoicing ne nomme aucun connecteur : celui de l'installation se déclare en répondant à l'événement
 * `getPlatform` par un observateur `lib/Invoicing.o.php` de son package, qui rend une closure par
 * opération de OPERATIONS. Une installation déclare au plus une plateforme.
 *
 * Sans plateforme, l'installation tourne encore : une lecture rend le vide (FALSE, NULL ou `[]`), et
 * une écriture lève PlatformMissingException, sous un code autre que 400. C'est une installation mal
 * câblée, jamais une donnée refusée, et chaque appelant d'une écriture se garde d'abord par une
 * lecture (`exists()`, `isConnected()`) ou par un `accept*`.
 *
 * Aucune opération ne rend ni ne prend un élément du connecteur : un scalaire, un tableau ou un
 * élément de invoicing.
 *
 * Le registre ne dépend d'aucune structure : ce sont des déclarations de code, identiques pour tous les
 * tenants, d'où la mémoïsation statique sans index. Ce que rendent les opérations dépend de la
 * structure connectée, et c'est le connecteur qui le mémoïse par structure.
 *
 * Tests : `invoicing/test/Platform.t.php`, et `pdp/test/Platform.t.php` pour la déclaration.
 */
class PlatformLib {

	use \Notifiable;

	const OPERATIONS = [
		'getValidPartner',
		'isConnectedPartner',
		'getSynchronization',
		'getDefaultAddress',
		'getAddressValues',
		'hasRefusedAddress',
		'isOwnAddress',
		'getIssuerPdf',
		'getFirstConnectionDate',
		'isRequest',
		'getSandboxAddresses',
		'getAddress',
		'getAddressByIdentifier',
		'getDefaultForSiren',
		'getFrenchDirectoryAddress',
		'getPeppolDirectoryAddress',
		'checkDirectory',
		'isPublicBeforeOpening',
		'checkAddresses',
		'send',
		'synchronizeInvoicing',
		'setDefaultAddress',
		'synchronize',
		'synchronizeWithValidToken',
		'synchronizeWithoutFail',
		'synchronizeInvoice',
		'sendEvent',
		'afterSendEvent',
		'forget',
	];

	// État de la synchronisation des factures de la structure avec la plateforme (`getSynchronization()`)
	const WAITING = 'waiting';
	const IN_PROGRESS = 'in-progress';
	const DONE = 'done';
	const FAIL = 'fail';

	private static ?array $platform = NULL;

	/**
	 * @return array<string, \Closure> vide sans plateforme
	 */
	public static function getPlatform(): array {

		return self::$platform ??= self::check(self::notify('getPlatform'));

	}

	/**
	 * Refuse deux plateformes, une opération que OPERATIONS ne connaît pas et une opération manquante.
	 * Pure, pour être éprouvée sur des déclarations construites par un test sans toucher au registre
	 * chargé.
	 *
	 * @return array<string, \Closure>
	 */
	public static function check(array $declarations): array {

		if($declarations === []) {
			return [];
		}

		if(count($declarations) > 1) {
			throw new \Exception('Only one invoicing platform can be declared, '.count($declarations).' are');
		}

		$platform = first($declarations);

		foreach($platform as $operation => $callback) {

			if(in_array($operation, self::OPERATIONS, TRUE) === FALSE) {
				throw new \Exception('Invoicing platform operation \''.$operation.'\' is unknown');
			}

			if($callback instanceof \Closure === FALSE) {
				throw new \Exception('Invoicing platform operation \''.$operation.'\' is not a closure');
			}

		}

		foreach(self::OPERATIONS as $operation) {

			if(array_key_exists($operation, $platform) === FALSE) {
				throw new \Exception('Invoicing platform operation \''.$operation.'\' is missing');
			}

		}

		return $platform;

	}

	public static function exists(): bool {

		return self::getPlatform() !== [];

	}

	/**
	 * L'opération d'écriture d'une structure, qui doit être celle de la base ouverte.
	 */
	private static function getWriteOnConnected(string $operation, \structure\Structure $eStructure): \Closure {

		$write = self::getWrite($operation);

		// Le connecteur lit la connexion de la structure ouverte, jamais celle qu'on lui passe : une autre
		// structure ferait écrire chez l'une avec la connexion de l'autre.
		if(\structure\Structure::isConnected($eStructure) === FALSE) {
			throw new PlatformStructureException($operation);
		}

		return $write;

	}

	/**
	 * L'opération d'écriture, que l'appelant n'atteint qu'avec une plateforme.
	 */
	private static function getWrite(string $operation): \Closure {

		$platform = self::getPlatform();

		if($platform === []) {
			throw new PlatformMissingException($operation);
		}

		return $platform[$operation];

	}

	// -------------------------------------------------------------------------
	// Lectures
	// -------------------------------------------------------------------------

	/**
	 * La structure connectée a-t-elle une connexion valide à la plateforme ?
	 *
	 * Lecture par son retour, mais pas sans effet : une connexion dont le jeton a expiré est
	 * renouvelée auprès de la plateforme, ce qui écrit et peut lever PlatformUnreachableException.
	 * Pour savoir de quelle connexion vient une facture, isConnectedPartner() répond sans appel.
	 */
	public static function isConnected(): bool {

		return self::getValidPartner() !== NULL;

	}

	/**
	 * L'identifiant du partenaire de la connexion valide de la structure connectée, celui que porte
	 * `partner` des factures, de leurs événements et des événements sortants. Renouvelle le jeton
	 * comme isConnected().
	 */
	public static function getValidPartner(): ?int {

		$platform = self::getPlatform();

		return $platform === [] ? NULL : $platform['getValidPartner']();

	}

	/**
	 * `$partner` est-il le partenaire de la connexion de la structure connectée, que son jeton soit
	 * valide ou non ? Se lit en base, sans appel à la plateforme. Sans partenaire, rien n'en provient.
	 */
	public static function isConnectedPartner(?int $partner): bool {

		$platform = self::getPlatform();

		if($platform === [] or $partner === NULL) {
			return FALSE;
		}

		return $platform['isConnectedPartner']($partner);

	}

	/**
	 * La dernière synchronisation des factures de la structure, `status` parmi WAITING à FAIL et `at`
	 * sa date, NULL sans connexion vérifiée.
	 *
	 * @return array{status: string, at: ?string}|null
	 */
	public static function getSynchronization(): ?array {

		$platform = self::getPlatform();

		return $platform === [] ? NULL : $platform['getSynchronization']();

	}

	/**
	 * L'adresse électronique par défaut de la structure, NULL sans adresse.
	 *
	 * @return array{id: int, identifier: string, name: ?string}|null
	 */
	public static function getDefaultAddress(): ?array {

		$platform = self::getPlatform();

		return $platform === [] ? NULL : $platform['getDefaultAddress']();

	}

	/**
	 * La structure a-t-elle une adresse en erreur ? FALSE sans plateforme.
	 */
	public static function hasRefusedAddress(): bool {

		$platform = self::getPlatform();

		return $platform === [] ? FALSE : $platform['hasRefusedAddress']();

	}

	/**
	 * Les adresses de la structure, sans leur scheme, dédoublonnées et triées, en clés et en valeurs.
	 *
	 * @return array<string, string>
	 */
	public static function getAddressValues(): array {

		$platform = self::getPlatform();

		return $platform === [] ? [] : $platform['getAddressValues']();

	}

	/**
	 * `$identifier` est-il une adresse de la structure dont elle reçoit les factures ?
	 */
	public static function isOwnAddress(?string $identifier): bool {

		$platform = self::getPlatform();

		if($platform === [] or $identifier === NULL) {
			return FALSE;
		}

		return $platform['isOwnAddress']($identifier);

	}

	/**
	 * Le PDF que l'émetteur a fait de sa facture, NULL s'il n'en a pas fait ou que la plateforme ne
	 * le rend pas.
	 */
	public static function getIssuerPdf(Invoicing $eInvoicing): ?string {

		$platform = self::getPlatform();

		return $platform === [] ? NULL : $platform['getIssuerPdf']($eInvoicing);

	}

	/**
	 * Le jour de la première connexion de la structure à la plateforme, dans la base de structure
	 * ouverte, NULL si elle ne s'y est jamais connectée.
	 */
	public static function getFirstConnectionDate(): ?string {

		$platform = self::getPlatform();

		return $platform === [] ? NULL : $platform['getFirstConnectionDate']();

	}

	/**
	 * `$request` désigne-t-elle une page du connecteur ?
	 */
	public static function isRequest(string $request): bool {

		$platform = self::getPlatform();

		return $platform === [] ? FALSE : $platform['isRequest']($request);

	}

	/**
	 * Les adresses de vendeur et d'acheteur du bac à sable de la plateforme, `seller` et `buyer`, que
	 * la dev substitue à celles des structures. NULL sans plateforme.
	 *
	 * @return array{seller: string, buyer: string}|null
	 */
	public static function getSandboxAddresses(): ?array {

		$platform = self::getPlatform();

		return $platform === [] ? NULL : $platform['getSandboxAddresses']();

	}

	/**
	 * Une adresse de la structure par son identifiant en base, NULL si elle n'existe pas.
	 *
	 * @return array{id: int, identifier: string, name: ?string}|null
	 */
	public static function getAddress(int $id): ?array {

		$platform = self::getPlatform();

		return $platform === [] ? NULL : $platform['getAddress']($id);

	}

	/**
	 * Une adresse de la structure par sa valeur, NULL si elle n'en a pas de telle.
	 *
	 * @return array{id: int, identifier: string, name: ?string}|null
	 */
	public static function getAddressByIdentifier(string $identifier): ?array {

		$platform = self::getPlatform();

		return $platform === [] ? NULL : $platform['getAddressByIdentifier']($identifier);

	}

	/**
	 * L'adresse que l'annuaire propose pour un SIREN, NULL s'il n'en connaît pas.
	 */
	public static function getDefaultForSiren(string $siren): ?string {

		$platform = self::getPlatform();

		return $platform === [] ? NULL : $platform['getDefaultForSiren']($siren);

	}

	/**
	 * L'adresse complète que l'annuaire français connaît pour `$address` d'un SIREN, et si elle est
	 * active, `[NULL, NULL]` s'il ne la connaît pas.
	 *
	 * @return array{0: ?string, 1: ?bool}
	 */
	public static function getFrenchDirectoryAddress(string $siren, string $address): array {

		$platform = self::getPlatform();

		return $platform === [] ? [NULL, NULL] : $platform['getFrenchDirectoryAddress']($siren, $address);

	}

	/**
	 * L'adresse complète que l'annuaire PEPPOL connaît pour `$address`, NULL s'il ne la connaît pas.
	 */
	public static function getPeppolDirectoryAddress(string $address): ?string {

		$platform = self::getPlatform();

		return $platform === [] ? NULL : $platform['getPeppolDirectoryAddress']($address);

	}

	/**
	 * `$address` d'un SIREN est-elle dans un annuaire ? Si oui, elle devient sa forme complète. NULL
	 * quand aucun annuaire ne peut être consulté.
	 *
	 * La référence est posée ici et non par la plateforme, dont les opérations relaient leurs arguments
	 * par valeur.
	 */
	public static function checkDirectory(string $siren, string &$address): ?bool {

		$platform = self::getPlatform();

		if($platform === []) {
			return NULL;
		}

		$found = $platform['checkDirectory']($siren, $address);

		if($found === NULL) {
			return FALSE;
		}

		$address = $found;

		return TRUE;

	}

	/**
	 * `$identifier` est-elle une adresse publique (Chorus Pro) que la plateforme ne dessert pas encore ?
	 */
	public static function isPublicBeforeOpening(?string $identifier): bool {

		$platform = self::getPlatform();

		return $platform === [] ? FALSE : $platform['isPublicBeforeOpening']($identifier);

	}

	// -------------------------------------------------------------------------
	// Écritures
	// -------------------------------------------------------------------------

	/**
	 * Rapatrie les adresses de la structure si elle n'en a pas encore par défaut.
	 */
	public static function checkAddresses(): void {

		self::getWrite('checkAddresses')();

	}

	/**
	 * Envoie une facture à la plateforme. Une facture vide quand rien n'est parti, l'échec logué.
	 */
	public static function send(\selling\Invoice $eInvoice): Invoicing {

		return self::getWriteOnConnected('send', $eInvoice['structure'])($eInvoice);

	}

	/**
	 * Relit chez la plateforme une facture en attente.
	 */
	public static function synchronizeInvoicing(Invoicing $eInvoicing): Invoicing {

		return self::getWrite('synchronizeInvoicing')($eInvoicing);

	}

	/**
	 * Fait de `$identifier` l'adresse par défaut de la structure, si elle en est une.
	 */
	public static function setDefaultAddress(string $identifier): void {

		self::getWrite('setDefaultAddress')($identifier);

	}

	/**
	 * Rapatrie les factures et les événements de la structure. Sans `$force`, ne repasse pas sur une
	 * synchronisation de moins d'une minute.
	 */
	public static function synchronize(\structure\Structure $eStructure, bool $force = FALSE): void {

		self::getWriteOnConnected('synchronize', $eStructure)($eStructure, $force);

	}

	/**
	 * Comme synchronize() forcé, seulement si le jeton de la connexion est encore valide : rien n'est
	 * renouvelé auprès de la plateforme.
	 */
	public static function synchronizeWithValidToken(\structure\Structure $eStructure): void {

		self::getWriteOnConnected('synchronizeWithValidToken', $eStructure)($eStructure);

	}

	/**
	 * La synchronisation qui suit un envoi : un échec ne l'annule ni ne le présente comme tel, la
	 * synchronisation de fond reprendra.
	 */
	public static function synchronizeWithoutFail(\structure\Structure $eStructure): void {

		self::getWriteOnConnected('synchronizeWithoutFail', $eStructure)($eStructure);

	}

	/**
	 * Relit une facture par son identifiant chez la plateforme.
	 *
	 * @param int|null $httpCode Rend le code HTTP de la lecture, NULL sans réponse
	 * @return Invoicing vide quand la plateforme n'a pas rendu la facture
	 */
	public static function synchronizeInvoice(\structure\Structure $eStructure, int $partnerId, ?int &$httpCode = NULL): Invoicing {

		['invoicing' => $eInvoicing, 'httpCode' => $httpCode] = self::getWriteOnConnected('synchronizeInvoice', $eStructure)($eStructure, $partnerId);

		return $eInvoicing;

	}

	/**
	 * Envoie un événement de cycle de vie sur une facture.
	 *
	 * @return array{id: ?int, httpCode: ?int, message: ?string} `id` NULL sur un échec
	 */
	public static function sendEvent(int $partnerId, string $status, array $options, ?string $attachmentHash, ?string $attachmentFilename): array {

		return self::getWrite('sendEvent')($partnerId, $status, $options, $attachmentHash, $attachmentFilename);

	}

	/**
	 * Ce que la plateforme retient d'un événement envoyé, sur la facture.
	 */
	public static function afterSendEvent(Invoicing $eInvoicing, string $status): void {

		self::getWrite('afterSendEvent')($eInvoicing, $status);

	}

	/**
	 * Oublie la connexion mémoïsée de la structure, valide ou non, qu'une reconnexion a pu remplacer.
	 * Sans plateforme, rien n'est mémoïsé.
	 */
	public static function forget(\structure\Structure $eStructure): void {

		$platform = self::getPlatform();

		if($platform !== []) {
			$platform['forget']($eStructure);
		}

	}

}

/**
 * Une écriture vers la plateforme sur une installation qui n'en déclare aucune.
 */
class PlatformMissingException extends \Exception {

	public function __construct(string $operation) {

		parent::__construct('No invoicing platform declared for \''.$operation.'\'', 500);

	}

}

/**
 * Une écriture vers la plateforme pour une structure autre que celle de la base ouverte, dont le
 * connecteur prendrait la connexion. Une erreur de l'appelant, jamais une donnée refusée.
 */
class PlatformStructureException extends \Exception {

	public function __construct(string $operation) {

		parent::__construct('Invoicing platform operation \''.$operation.'\' on a structure that is not the connected one', 500);

	}

}

/**
 * La plateforme n'a pas répondu : rien n'est arrivé, rien n'a été écrit, seulement à réessayer plus
 * tard.
 */
class PlatformUnreachableException extends \Exception {

	/**
	 * @param string $fqn le message que le connecteur affiche pour cette panne
	 */
	public function __construct(private string $fqn, \Throwable $previous) {

		parent::__construct($previous->getMessage(), $previous->getCode(), $previous);

	}

	public function getFqn(): string {
		return $this->fqn;
	}

}
?>
