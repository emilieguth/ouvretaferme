<?php
namespace account;

/**
 * Les comptes des cahiers de caisse que le plan générique ne porte pas, recréés par
 * `AccountLib::duplicateForFinancialYear()` quand il repart du générique (`cash\RegisterLib::getAccountsRecreated()`) :
 * le premier exercice ouvert après la réinitialisation de la comptabilité, ou un exercice qui change de
 * plan. Un cahier gardé par la réinitialisation cite ses numéros, que le générique ne porterait pas sans eux.
 *
 * Décor : F1, qui n'a aucun cahier, exercices 2026 et 2027 ouverts au plan agricole. L'exercice 2026 passe
 * au plan général pour que 2027, dont c'est l'exercice précédent, reparte du générique agricole : c'est le
 * chemin d'un plan changé, le même que celui d'un premier exercice, sans effacer ceux de F1.
 *
 * Lancement : dev/test package=account file=RegisterAccountRecreated
 */
class RegisterAccountRecreatedTest extends \bank\BankFixtureTest {

	const CLASS_REGISTER = '51153';
	const CLASS_BANK = '58199';
	const CLASS_FEE = '62781';
	const CLASS_FEE_CASH_RECEIPTS = '60099';

	/**
	 * Un compte porte son auteur, que `SPECIAL(user)` ne peuple qu'avec un utilisateur connecté : la recopie
	 * se joue dans le produit à l'ouverture d'un exercice, par un membre de la structure.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->setAdminOnline();

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline(new \user\User());

		parent::tearDown();

	}

	public function testTheAccountsOfTheRegistersAreRecreated(): void {

		$eMethod = $this->createMethod();
		$eMethodOther = $this->createMethod();

		$this->createRegisterWithAccounts($eMethod, self::CLASS_REGISTER, self::CLASS_BANK, self::CLASS_FEE);
		$this->createRegisterWithAccounts($eMethodOther, self::CLASS_REGISTER, '512', self::CLASS_FEE_CASH_RECEIPTS);

		$cAccount = $this->duplicateFromGeneric();

		$expected = [
			self::CLASS_REGISTER => 'Cahier de caisse '.$eMethod['name'],
			self::CLASS_BANK => 'Virements internes '.$eMethod['name'],
			self::CLASS_FEE => 'Services bancaires et assimilés '.$eMethod['name'],
			self::CLASS_FEE_CASH_RECEIPTS => 'Achats '.$eMethodOther['name'],
		];

		foreach($expected as $class => $description) {

			if($this->assertTrue($cAccount->offsetExists($class), 'le compte '.$class.' est recréé') === FALSE) {
				continue;
			}

			$this->assertEquals([$description, TRUE, TRUE], [$cAccount[$class]['description'], $cAccount[$class]['custom'], $cAccount[$class]['visible']], 'le compte '.$class.' est personnalisé, visible et nommé d\'après son cahier');

		}

		if($this->assertTrue($cAccount->offsetExists('512'), 'le 512 du générique est dans le plan') === FALSE) {
			return;
		}

		$this->assertEquals('Banques', $cAccount['512']['description'], 'un compte du générique garde son libellé, même cité par un cahier');
		$this->assertFalse($cAccount['512']['custom'], 'et n\'est pas personnalisé');

	}

	/**
	 * Le parent est la plus longue classe du générique de trois chiffres au plus : 627 et non 6278, que le
	 * générique agricole porte aussi.
	 */
	public function testTheParentHasAtMostThreeDigits(): void {

		$eMethod = $this->createMethod();

		$this->createRegisterWithAccounts($eMethod, NULL, NULL, '62789');

		$cAccount = $this->duplicateFromGeneric();

		if($this->assertTrue($cAccount->offsetExists('62789'), 'le compte 62789 est recréé') === FALSE) {
			return;
		}

		$this->assertEquals('Services bancaires et assimilés '.$eMethod['name'], $cAccount['62789']['description'], 'le libellé de 627, pas celui de 6278');

	}

	public function testANumberSharedByTwoRegistersTakesTheOldest(): void {

		$eMethodOldest = $this->createMethod();

		$this->createRegisterWithAccounts($eMethodOldest, self::CLASS_REGISTER, NULL, NULL);
		$this->createRegisterWithAccounts($this->createMethod(), self::CLASS_REGISTER, NULL, NULL);

		$cAccount = $this->duplicateFromGeneric();

		if($this->assertTrue($cAccount->offsetExists(self::CLASS_REGISTER), 'le compte '.self::CLASS_REGISTER.' est recréé') === FALSE) {
			return;
		}

		$this->assertEquals('Cahier de caisse '.$eMethodOldest['name'], $cAccount[self::CLASS_REGISTER]['description'], 'le nom du cahier au plus petit identifiant');

	}

	/**
	 * L'exercice suivant repart de son précédent, qui porte déjà le compte recréé : il le recopie tel quel,
	 * une fois, sans le recréer.
	 */
	public function testTheNextFinancialYearCopiesWithoutRecreating(): void {

		$eFinancialYear2026 = $this->financialYearByYear('2026');
		$eFinancialYear2027 = $this->financialYearByYear('2027');

		$this->createRegisterWithAccounts($this->createMethod(), self::CLASS_REGISTER, NULL, NULL);

		$eAccount = new Account([
			'financialYear' => $eFinancialYear2026,
			'class' => self::CLASS_REGISTER,
			'description' => 'Compte du cahier en 2026',
			'custom' => TRUE,
			'visible' => TRUE,
			'status' => Account::ACTIVE,
		]);

		// Sans `build()` : le formulaire vérifierait la classe parente et le libellé, que le cas ne lit pas
		AccountLib::create($eAccount);

		// Écrit hors du Lib : la recopie ne se joue que sur un exercice sans compte, état que seul l'effacement
		// du plan pose, et le cas ne regarde que ce qu'elle écrit
		Account::model()
			->whereFinancialYear($eFinancialYear2027)
			->delete();

		AccountLib::duplicateForFinancialYear($eFinancialYear2027);

		$cAccount = Account::model()
			->select(['description'])
			->whereFinancialYear($eFinancialYear2027)
			->whereClass(self::CLASS_REGISTER)
			->getCollection();

		$this->assertEquals(['Compte du cahier en 2026'], $cAccount->getColumn('description'), 'le compte est recopié une fois, sous le libellé de l\'exercice précédent');

	}

	private function createRegisterWithAccounts(\payment\Method $eMethod, ?string $accountNumber, ?string $bankAccountNumber, ?string $feeAccountNumber): void {

		$eRegister = $this->createRegister(eMethod: $eMethod);

		// Sans `build()` : le formulaire du cahier lie ses comptes à `hasAccounts` et vérifie qu'ils existent
		// dans l'exercice, alors que le cas éprouve justement des numéros que le plan ne porte pas
		\cash\Register::model()->update($eRegister, [
			'accountNumber' => $accountNumber,
			'bankAccountNumber' => $bankAccountNumber,
			'feeAccountNumber' => $feeAccountNumber,
		]);

	}

	/**
	 * L'exercice 2027 refait à partir du générique agricole, ses comptes rendus par numéro.
	 */
	private function duplicateFromGeneric(): \Collection {

		$eFinancialYear2026 = $this->financialYearByYear('2026');
		$eFinancialYear2027 = $this->financialYearByYear('2027');

		// Sans `build()` : le plan d'un exercice se choisit à son ouverture, et seul compte ici que celui de
		// 2026 diffère de celui de 2027
		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear2026['id'])
			->update(['plan' => \financialYear\FinancialYear::GENERAL]);

		// Écrit hors du Lib : la recopie ne se joue que sur un exercice sans compte, état que seul l'effacement
		// du plan pose, et le cas ne regarde que ce qu'elle écrit
		Account::model()
			->whereFinancialYear($eFinancialYear2027)
			->delete();

		AccountLib::duplicateForFinancialYear(\financialYear\FinancialYearLib::getById($eFinancialYear2027['id']));

		return Account::model()
			->select(['class', 'description', 'custom', 'visible'])
			->whereFinancialYear($eFinancialYear2027)
			->getCollection(index: 'class');

	}

}
?>
