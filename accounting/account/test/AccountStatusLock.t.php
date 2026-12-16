<?php
namespace account;

/**
 * Un numéro de compte employé ne se désactive plus.
 *
 * La suppression était gardée depuis toujours (`acceptDelete()` : `custom` et pas employé), la
 * désactivation ne l'était par rien — `acceptUpdateStatus()` se réduisait à `$this['custom']`, et
 * le callback `status.check` ne revérifiait que la même chose. Un compte porté par 268 produits et
 * 277 lignes de vente (structure #7, compte 70112, mesuré le 2026-09-01) se désactivait d'un clic,
 * et disparaissait alors des sélecteurs de saisie d'écriture, qui filtrent sur `status = ACTIVE`.
 *
 * La garde vit à deux endroits parce qu'elle répond à deux questions :
 * - `acceptDisable()` dit si le compte accepte d'être désactivé, et c'est ce que l'écran grise ;
 * - `status.check` refuse la valeur postée, parce qu'un POST se contourne.
 *
 * ⚠️ Elle ne pouvait pas tenir dans `acceptUpdateStatus()` seul : `AccountLib::update()` recalcule
 * `getPropertiesUpdate()` **après** `build()`, donc sur un élément qui porte déjà la valeur cible.
 * Une garde qui y lit `$this['status']` retirerait `status` de la liste des propriétés à écrire, et
 * la réactivation d'un compte employé serait ignorée sans le moindre message.
 *
 * Lancement : dev/test package=account file=AccountStatusLock
 */
class AccountStatusLockTest extends AccountingTest {

	public function tearDown(): void {

		AccountLib::emptyCache($this->eStructure, $this->financialYearByYear('2026'));

		parent::tearDown();

	}

	/**
	 * Le contrôle sait ne pas trouver : un compte que rien n'emploie se désactive.
	 *
	 * Sans cette moitié, un `acceptDisable()` qui rendrait toujours FALSE passerait pour une garde.
	 */
	public function testAnUnusedAccountStillDisables(): void {

		$eAccount = $this->createCustomAccount('60681');

		$this->assertEquals(TRUE, $eAccount->acceptDisable(), 'rien n\'emploie ce compte');

		$this->assertEquals(TRUE, $this->buildStatus($eAccount, Account::INACTIVE), 'la désactivation est acceptée');

	}

	/** Le contrôle sait trouver : une écriture au compte ferme la désactivation. */
	public function testAnAccountUsedByAnEntryCannotBeDisabled(): void {

		$eAccount = $this->createCustomAccount('60682');

		$this->createOperationOn('60682');

		$this->assertEquals(FALSE, $eAccount->acceptDisable(), 'l\'écriture emploie le compte');

		$this->assertEquals(FALSE, $this->buildStatus($eAccount, Account::INACTIVE), 'et le POST est refusé aussi');

	}

	/**
	 * La réactivation reste ouverte, même sur un compte employé.
	 *
	 * L'ordre inverse est atteignable : un compte se désactive tant que rien ne l'emploie, puis un
	 * produit s'y configure — le sélecteur de compte des produits ne filtre pas sur le statut. Fermer
	 * la réactivation enfermerait le compte dans un état dont personne ne pourrait le sortir.
	 */
	public function testAUsedAccountCanStillBeReactivated(): void {

		$eAccount = $this->createCustomAccount('60683');

		Account::model()->update($eAccount, ['status' => Account::INACTIVE]);
		$eAccount['status'] = Account::INACTIVE;

		$this->createOperationOn('60683');

		$this->assertEquals(FALSE, $eAccount->acceptDisable(), 'le compte est employé');

		$this->assertEquals(TRUE, $this->buildStatus($eAccount, Account::ACTIVE), 'la réactivation passe quand même');

	}

	/**
	 * `DELETED` est la troisième valeur de l'énumération, et aucun écran ne la produit.
	 *
	 * Elle traversait la garde et s'écrivait : le ternaire n'aiguillait que sur `INACTIVE`, tout le
	 * reste retombait sur la branche qui ne regarde que `custom`. Un compte `deleted` s'affichait
	 * alors « Désactivé », l'écran testant `=== Account::ACTIVE` : le stockage et l'affichage
	 * divergeaient sans que rien ne le signale.
	 */
	public function testTheDeletedStatusIsRefused(): void {

		$eAccount = $this->createCustomAccount('60685');

		$this->assertEquals(FALSE, $this->buildStatus($eAccount, Account::DELETED), 'le statut supprimé ne se poste pas');
		$this->assertEquals(FALSE, $this->buildStatus($eAccount, 'quelque-chose'), 'ni une valeur hors énumération');
		$this->assertEquals(TRUE, $this->buildStatus($eAccount, Account::INACTIVE), 'alors que le statut attendu passe');

	}

	/**
	 * Un champ non posté n'est pas un compte employé, et ne doit pas rendre le message de l'usage.
	 *
	 * Les causes de refus portaient une seule clé de fail : un POST amputé de `status` sur un compte
	 * que rien n'emploie répondait « il est déjà employé ». Le reste du fichier sépare ses causes une
	 * par une, c'est la règle qu'on rejoint.
	 *
	 * Une troisième cause, « ce compte n'est pas personnalisé », n'a pas sa clé : elle ne peut se
	 * lever nulle part. `status` n'entre dans les propriétés construites que si
	 * `acceptUpdateStatus()` est vrai, et la route `doUpdateStatus` refuse avant `build()`.
	 */
	public function testEachRefusalCarriesItsOwnCause(): void {

		$eAccountFree = $this->createCustomAccount('60686');

		// Le schéma refuse avant la règle : un enum non nullable n'admet pas l'absence
		$this->assertEquals(TRUE, $this->failIs($eAccountFree, NULL, 'Account::status.check'), 'champ non posté : valeur invalide');
		$this->assertEquals(FALSE, $this->failIs($eAccountFree, NULL, 'Account::status.used'), 'et surtout pas le message de l\'usage');

		$this->createOperationOn('60686');

		$this->assertEquals(TRUE, $this->failIs($eAccountFree, Account::INACTIVE, 'Account::status.used'), 'compte employé : usage');
		$this->assertEquals(FALSE, $this->failIs($eAccountFree, Account::INACTIVE, 'Account::status.check'), 'et pas celui de la valeur');

	}

	/**
	 * Un compte du plan livré n'a pas de statut modifiable du tout, employé ou non.
	 *
	 * C'est `acceptUpdateStatus()`, la porte du champ, que la nouvelle garde ne devait pas déplacer.
	 */
	public function testAPlanAccountKeepsItsStatusLocked(): void {

		$eAccount = new Account(['financialYear' => $this->financialYearByYear('2026'), 'custom' => FALSE, 'status' => Account::ACTIVE, 'class' => '607', 'isUsed' => FALSE]);

		$this->assertEquals(FALSE, $eAccount->acceptUpdateStatus(), 'le statut d\'un compte du plan ne se touche pas');
		$this->assertEquals(FALSE, $eAccount->acceptDisable(), 'donc il ne se désactive pas non plus');

	}

	/**
	 * La liste des emplois est celle de la suppression, pas une seconde liste à tenir à jour.
	 *
	 * Deux gardes qui répondent à la même question par deux inventaires différents finissent par
	 * diverger : ce test échoue le jour où l'une des deux cesse de passer par `isUsed()`.
	 */
	public function testDisableAndDeleteShareTheSameInventory(): void {

		$eAccount = $this->createCustomAccount('60684');

		$this->assertEquals(TRUE, $eAccount->acceptDisable(), 'inemployé : désactivable');
		$this->assertEquals(TRUE, $eAccount->acceptDelete(), 'et supprimable');

		$this->createOperationOn('60684');

		$this->assertEquals(FALSE, $eAccount->acceptDisable(), 'employé : plus désactivable');
		$this->assertEquals(FALSE, $eAccount->acceptDelete(), 'ni supprimable');

	}

	/**
	 * Une fiche client qui cite le compte comme contrepartie d'autoconsommation ferme sa
	 * désactivation et sa suppression : l'import l'écrit sous ce numéro, et retiré du plan il
	 * laisserait la fiche sur un compte que l'import ne peut plus écrire.
	 */
	public function testAnAccountCarriedByACustomerCannotBeDisabledNorDeleted(): void {

		$eAccount = $this->createCustomAccount('45519');

		$this->assertEquals(TRUE, $eAccount->acceptDelete(), 'aucune fiche ne le cite encore');

		$eCustomer = new \selling\Customer([
			'structure' => \structure\StructureLib::getById(static::STRUCTURE),
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'name' => 'Statut du compte '.uniqid(),
			'firstName' => 'Décor',
			'lastName' => 'Statut du compte',
			'email' => 'account-status-lock-ai-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
			'accountingNature' => \selling\Customer::SELF_CONSUMPTION,
			'accountingAccountNumber' => '45519',
		]);

		// build() est écarté : il demanderait un tiers rattaché à l'associé, alors que le cas éprouve
		// le côté du compte, quel que soit le chemin par lequel la fiche a reçu son numéro
		\selling\CustomerLib::create($eCustomer);

		$this->emptyUsedCache();

		$this->assertEquals(FALSE, $eAccount->acceptDisable(), 'la fiche emploie le compte : plus désactivable');
		$this->assertEquals(FALSE, $eAccount->acceptDelete(), 'ni supprimable');
		$this->assertEquals(TRUE, $this->failIs($eAccount, Account::INACTIVE, 'Account::status.used'), 'et le POST est refusé pour cette raison');

	}

	/**
	 * Un compte créé pour le test, sur l'exercice 2026 de la structure de référence.
	 *
	 * `isUsed` n'est pas posé sur l'élément : les accepts recalculent, comme sur la route d'écriture,
	 * qui n'a pas d'`applyElement` pour le poser.
	 */
	private function createCustomAccount(string $class): Account {

		$eAccount = new Account([
			'financialYear' => $this->financialYearByYear('2026'),
			'class' => $class,
			'description' => 'Compte de test '.$class,
			'custom' => TRUE,
			'visible' => TRUE,
			'status' => Account::ACTIVE,
			// SPECIAL(user) ne se peuple pas hors session web
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		AccountLib::create($eAccount);

		$this->emptyUsedCache();

		return $eAccount;

	}

	private function createOperationOn(string $accountNumber): void {

		\journal\OperationLib::createFromValues([
			'financialYear' => $this->financialYearByYear('2026')['id'],
			'date' => '2026-08-07',
			'accountNumber' => $accountNumber,
			'accountLabel' => AccountLabelLib::pad($accountNumber),
			'journalCode' => \journal\JournalCodeLib::getById(1)['id'],
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'description' => 'Écriture de test',
			'type' => \journal\Operation::DEBIT,
			'amount' => 10.00,
		]);

		$this->emptyUsedCache();

	}

	/**
	 * `AccountLib::getUsed()` mémoïse par structure pour ne pas rejouer ses vingt-deux requêtes à
	 * chaque ligne de la liste : ce qu'un test vient d'écrire ne s'y voit pas sans purge.
	 */
	private function emptyUsedCache(): void {

		AccountLib::emptyCache($this->eStructure, $this->financialYearByYear('2026'));

	}

	/**
	 * Le POST tel que la route `doUpdateStatus` le reçoit : la garde serveur, pas l'affichage.
	 *
	 * `$status` à NULL vaut « champ non posté » : `Data.php` lit `$input[$property] ?? NULL`, et
	 * c'est ce que reçoit un POST amputé.
	 */
	private function buildStatus(Account $eAccount, ?string $status): bool {

		$fw = new \FailWatch();

		$eAccount->build(['status'], $status === NULL ? [] : ['status' => $status], new \PropertyList('update'));

		return $fw->ok();

	}

	/** Le refus attendu est-il celui qui est levé ? C'est lui qui choisit le message affiché. */
	private function failIs(Account $eAccount, ?string $status, string $fail): bool {

		$fw = new \FailWatch();

		$eAccount->build(['status'], $status === NULL ? [] : ['status' => $status], new \PropertyList('update'));

		return $fw->has($fail);

	}

}
?>
