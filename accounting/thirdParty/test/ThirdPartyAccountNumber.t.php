<?php
namespace thirdParty;

/**
 * Numéros de compte fournisseur et client d'un tiers (ThirdParty::supplierAccountNumber et
 * customerAccountNumber), décidés le 16/09/2026.
 *
 * Le numéro n'est pas un compte du plan : c'est une donnée du tiers, le préfixe 401 ou 411 fixé par la
 * propriété puis 5 à 7 caractères alphanumériques saisis, tels quels (décidé le 2026-11-08). La taille
 * se juge avant le reste, et une seule erreur s'affiche à la fois. Il ne se renseigne qu'avec un exercice ouvert tenu à
 * l'engagement, ne peut être ni celui d'un autre tiers ni un compte du plan, ni commencer ou prolonger
 * le numéro d'un autre tiers ou un compte de 8 du plan, et en retour le plan refuse un numéro qu'un
 * tiers porte déjà (Account::class.takenByThirdParty).
 *
 * Tenue : le décor F1 tient ses exercices ouverts à l'engagement. Les deux tests qui éprouvent
 * l'absence d'engagement les basculent tous en trésorerie par AccountingTypeLib::requalify(),
 * dans leur transaction.
 *
 * Lancement : dev/test package=thirdParty file=ThirdPartyAccountNumber
 */
class ThirdPartyAccountNumberTest extends \account\AccountingTest {

	public function testAnEmptyFieldStaysEmpty(): void {

		$fw = new \FailWatch();
		$eThirdParty = $this->build(['supplierAccountNumber' => '']);

		$this->assertEquals(TRUE, $fw->ok(), 'un champ vide ne lève rien');
		$this->assertEquals(NULL, $eThirdParty['supplierAccountNumber'], 'et ne pose aucun numéro');

	}

	public function testTheSuffixTakesItsPrefixAndUppercase(): void {

		$fw = new \FailWatch();
		$eThirdParty = $this->build(['supplierAccountNumber' => '00001', 'customerAccountNumber' => 'ab001']);

		$this->assertEquals(TRUE, $fw->ok(), 'deux suffixes de 5 caractères passent');
		$this->assertEquals('40100001', $eThirdParty['supplierAccountNumber'], 'le fournisseur est préfixé 401');
		$this->assertEquals('411AB001', $eThirdParty['customerAccountNumber'], 'le client est préfixé 411 et mis en majuscules');

	}

	public function testASuffixIsFiveToSevenCharactersLong(): void {

		$fw = new \FailWatch();
		$eThirdParty = $this->build(['customerAccountNumber' => 'valerie']);
		$this->assertEquals(TRUE, $fw->ok(), 'un suffixe de 7 caractères passe');
		$this->assertEquals('411VALERIE', $eThirdParty['customerAccountNumber'], 'et garde ses 10 caractères');

		$fw = new \FailWatch();
		$eThirdParty = $this->build(['supplierAccountNumber' => 'val']);
		$this->assertEquals(['ThirdParty::supplierAccountNumber.tooShort'], array_column($fw->get(), 1), 'un suffixe de 3 caractères est trop court, et rien n\'est complété');

		$fw = new \FailWatch();
		$this->build(['supplierAccountNumber' => 'abcd']);
		$this->assertEquals(['ThirdParty::supplierAccountNumber.tooShort'], array_column($fw->get(), 1), 'un suffixe de 4 caractères est trop court');

		$fw = new \FailWatch();
		$this->build(['supplierAccountNumber' => 'abcdefgh']);
		$this->assertEquals(['ThirdParty::supplierAccountNumber.tooLong'], array_column($fw->get(), 1), 'un suffixe de 8 caractères est trop long, sans le refus du schéma en plus');

	}

	/** Décidé le 2026-11-08 : la taille d'abord, puis le numéro déjà attribué, et une seule erreur. */
	public function testTheSizeIsJudgedBeforeTheCollisions(): void {

		$this->createAccount('4118');

		$fw = new \FailWatch();
		$this->build(['customerAccountNumber' => '8']);
		$this->assertEquals(['ThirdParty::customerAccountNumber.tooShort'], array_column($fw->get(), 1), '8 est trop court, et le compte 4118 n\'est pas cité en plus');

		$this->createThirdParty('TEST numéro de compte taille', ['customerAccountNumber' => 'abcde']);

		$fw = new \FailWatch();
		$this->build(['customerAccountNumber' => 'abcdefgh']);
		$this->assertEquals(['ThirdParty::customerAccountNumber.tooLong'], array_column($fw->get(), 1), '411ABCDEFGH est trop long avant de prolonger 411ABCDE');

	}

	public function testTheSuffixIsAlphanumeric(): void {

		$fw = new \FailWatch();
		$this->build(['customerAccountNumber' => 'a-001']);
		$this->assertEquals(['ThirdParty::customerAccountNumber.format'], array_column($fw->get(), 1), 'un tiret : le format refuse');

	}

	public function testANumberIsKeptOutsideAccrual(): void {

		$this->openCash();

		$fw = new \FailWatch();
		$eThirdParty = $this->build(['supplierAccountNumber' => '00001']);

		$this->assertEquals(FALSE, $fw->ko(), 'sans exercice à l\'engagement, le numéro est accepté');
		$this->assertEquals('40100001', $eThirdParty['supplierAccountNumber'], 'avec son préfixe');

	}

	public function testANumberHeldByAnotherThirdPartyIsRefused(): void {

		$eThirdPartyFirst = $this->createThirdParty('TEST numéro de compte A', ['supplierAccountNumber' => '00001']);

		$fw = new \FailWatch();
		$this->build(['supplierAccountNumber' => '00001']);
		$this->assertEquals(TRUE, $fw->has('ThirdParty::supplierAccountNumber.taken'), 'le même numéro sur un autre tiers est refusé');

		$fw = new \FailWatch();
		$this->build(['supplierAccountNumber' => '00001'], $eThirdPartyFirst);
		$this->assertEquals(TRUE, $fw->ok(), 'le tiers qui le porte peut le reposer sur lui-même');

	}

	public function testANumberThatStartsOrExtendsAnotherIsRefused(): void {

		$eThirdPartyShort = $this->createThirdParty('TEST numéro de compte E', ['customerAccountNumber' => 'abcde']);

		$fw = new \FailWatch();
		$this->build(['customerAccountNumber' => 'abcdef']);
		$this->assertEquals(TRUE, $fw->has('ThirdParty::customerAccountNumber.extends'), '411ABCDEF prolonge 411ABCDE');
		$this->assertEquals(FALSE, $fw->has('ThirdParty::customerAccountNumber.taken'), 'sans être le même numéro');

		$this->createThirdParty('TEST numéro de compte F', ['customerAccountNumber' => 'wxyz123']);

		$fw = new \FailWatch();
		$this->build(['customerAccountNumber' => 'wxyz12']);
		$this->assertEquals(TRUE, $fw->has('ThirdParty::customerAccountNumber.extends'), '411WXYZ12 commence 411WXYZ123');

		$fw = new \FailWatch();
		$this->build(['customerAccountNumber' => 'wxyz1x']);
		$this->assertEquals(TRUE, $fw->ok(), '411WXYZ1X ne commence ni ne prolonge 411WXYZ123 : les 8 premiers communs ne suffisent pas');

		$fw = new \FailWatch();
		$this->build(['customerAccountNumber' => 'abcde'], $eThirdPartyShort);
		$this->assertEquals(TRUE, $fw->ok(), 'le tiers qui porte un numéro peut le reposer sur lui-même');

	}

	/** Décidé le 2026-11-08 : une fiche déjà en collision reste modifiable tant que son numéro ne change pas. */
	public function testACollisionIsCheckedOnlyWhenTheNumberChanges(): void {

		$eThirdParty = $this->createThirdParty('TEST numéro de compte en collision', ['supplierAccountNumber' => 'qrs00', 'customerAccountNumber' => 'qrstuvw']);

		// Posés après le tiers, sans build(), comme les comptes que la reprise d'un plan a pu écrire avant la règle
		$this->createAccount('401QRS');
		$this->createAccount('411QRSTU');

		$fw = new \FailWatch();
		$this->build(['name' => 'TEST numéro de compte en collision renommé', 'supplierAccountNumber' => 'qrs00', 'customerAccountNumber' => 'qrstuvw'], $eThirdParty);
		$this->assertEquals(TRUE, $fw->ok(), 'le nom se change sans toucher aux numéros, même en collision avec 401QRS et 411QRSTU, que le journal écrit 401QRS00 et 411QRSTU');

		$this->createAccount('401XYZ');

		$fw = new \FailWatch();
		$this->build(['supplierAccountNumber' => 'xyz00'], $eThirdParty);
		$this->assertEquals(TRUE, $fw->has('ThirdParty::supplierAccountNumber.taken'), 'un numéro qui change se contrôle : 401XYZ00 est le libellé du compte 401XYZ');

	}

	public function testANumberThatExtendsAnAccountOfThePlanIsRefused(): void {

		$this->createAccount('41100001');

		$fw = new \FailWatch();
		$this->build(['customerAccountNumber' => '0000123']);
		$this->assertEquals(TRUE, $fw->has('ThirdParty::customerAccountNumber.extends'), '4110000123 prolonge le compte 41100001 du plan');

		$fw = new \FailWatch();
		$this->build(['customerAccountNumber' => '0000223']);
		$this->assertEquals(TRUE, $fw->ok(), '4110000223 ne prolonge aucun compte de 8 du plan, 411 et 4110 le commencent comme tout numéro');

	}

	public function testANumberOfThePlanIsRefused(): void {

		$this->createAccount('40100007');

		$fw = new \FailWatch();
		$this->build(['supplierAccountNumber' => '00007']);

		$this->assertEquals(TRUE, $fw->has('ThirdParty::supplierAccountNumber.taken'), 'un compte du plan n\'est pas attribuable à un tiers');

	}

	/** Le compte 4118 s'écrit 41180000 au journal : il a le numéro du tiers de suffixe 80000, dans un sens comme dans l'autre. */
	public function testAShortAccountOfThePlanCollidesOnceCompleted(): void {

		$this->createAccount('4118');

		$fw = new \FailWatch();
		$this->build(['customerAccountNumber' => '80000']);
		$this->assertEquals(TRUE, $fw->has('ThirdParty::customerAccountNumber.taken'), 'le suffixe 80000 donne 41180000, le numéro du compte 4118');

		$fw = new \FailWatch();
		$this->build(['customerAccountNumber' => '81000']);
		$this->assertEquals(TRUE, $fw->ok(), '41181000 n\'est le numéro d\'aucun compte');

		$fw = new \FailWatch();
		$this->build(['customerAccountNumber' => '8000099']);
		$this->assertEquals(TRUE, $fw->has('ThirdParty::customerAccountNumber.extends'), '4118000099 prolonge 41180000, le libellé du compte 4118');

		$this->createThirdParty('TEST numéro de compte court', ['customerAccountNumber' => '70000']);

		$fw = new \FailWatch();
		$eAccount = new \account\Account(['financialYear' => $this->findFinancialYearByYear('2026')]);
		$eAccount->build(['class'], ['class' => '4117']);
		$this->assertEquals(TRUE, $fw->has('Account::class.takenByThirdParty'), 'le plan refuse 4117, que le journal écrirait 41170000 comme le tiers');

	}

	/** Décidé le 2026-11-07 : un compte de 8 qui commence le numéro d'un tiers se confondrait avec lui dans la balance. */
	public function testThePlanRefusesAnAccountThatStartsAThirdPartyNumber(): void {

		$this->createThirdParty('TEST numéro de compte long', ['customerAccountNumber' => '0000123']);

		$eAccount = new \account\Account(['financialYear' => $this->findFinancialYearByYear('2026')]);

		$fw = new \FailWatch();
		$eAccount->build(['class'], ['class' => '41100001']);
		$this->assertEquals(TRUE, $fw->has('Account::class.extendsThirdParty'), '41100001 commence le numéro 4110000123');

		$fw = new \FailWatch();
		$eAccount->build(['class'], ['class' => '41100002']);
		$this->assertEquals(FALSE, $fw->has('Account::class.extendsThirdParty'), '41100002 ne commence aucun numéro');

		$fw = new \FailWatch();
		$eAccount->build(['class'], ['class' => '4119']);
		$this->assertEquals(FALSE, $fw->has('Account::class.extendsThirdParty'), '4119 s\'écrit 41190000, qui ne commence aucun numéro');

		$this->createThirdParty('TEST numéro de compte long 9', ['customerAccountNumber' => '9000012']);

		$fw = new \FailWatch();
		$eAccount->build(['class'], ['class' => '4119']);
		$this->assertEquals(TRUE, $fw->has('Account::class.extendsThirdParty'), '4119 s\'écrit 41190000, qui commence 4119000012');

	}

	/** Décidé le 2026-11-07 : le numéro proposé est un numéro que la fiche accepte. */
	public function testTheNextNumberSkipsOneThatAThirdPartyExtends(): void {

		$this->createThirdParty('TEST numéro de compte qui prolonge', ['customerAccountNumber' => '0000123']);

		$this->assertEquals('41100002', ThirdPartyLib::getNextAccountNumber('customerAccountNumber'), '41100001 commence 4110000123, le suivant est proposé');

	}

	public function testTheNextNumberSkipsOneThatAnAccountOfThePlanTakes(): void {

		$this->createThirdParty('TEST numéro de compte avant le plan', ['customerAccountNumber' => '00009']);
		$this->createAccount('4110001');

		$this->assertEquals('41100011', ThirdPartyLib::getNextAccountNumber('customerAccountNumber'), '41100010 est le libellé au journal du compte 4110001, le suivant est proposé');

	}

	public function testThePlanRefusesANumberHeldByAThirdParty(): void {

		$this->createThirdParty('TEST numéro de compte B', ['customerAccountNumber' => '00009']);

		$fw = new \FailWatch();
		$eAccount = new \account\Account(['financialYear' => $this->findFinancialYearByYear('2026')]);
		$eAccount->build(['class'], ['class' => '41100009']);

		$this->assertEquals(TRUE, $fw->has('Account::class.takenByThirdParty'), 'le plan refuse le numéro d\'un tiers');

		$fw = new \FailWatch();
		$eAccount->build(['class'], ['class' => '41100010']);

		$this->assertEquals(FALSE, $fw->has('Account::class.takenByThirdParty'), 'et accepte le voisin');

	}

	public function testTheNextFreeNumberFollowsThePlanAndTheThirdParties(): void {

		$this->assertEquals('40100001', ThirdPartyLib::getNextAccountNumber('supplierAccountNumber'), 'sans rien, le premier de la série');

		$this->createThirdParty('TEST numéro de compte C', ['supplierAccountNumber' => '00005', 'customerAccountNumber' => 'ab999']);
		$this->assertEquals('40100006', ThirdPartyLib::getNextAccountNumber('supplierAccountNumber'), 'après le tiers, le suivant');
		$this->assertEquals('41100001', ThirdPartyLib::getNextAccountNumber('customerAccountNumber'), 'un numéro avec des lettres ne compte pas');

		$this->createAccount('40100020');
		$this->assertEquals('40100021', ThirdPartyLib::getNextAccountNumber('supplierAccountNumber'), 'le plan compte aussi');

	}

	public function testGetFirstOpenAccrualFindsTheAccrualFinancialYear(): void {

		$this->assertEquals($this->findFinancialYearByYear('2026')['id'], \financialYear\FinancialYearLib::getFirstOpenAccrual()['id'], 'l\'exercice ouvert à l\'engagement est trouvé');

		$this->openCash();

		$this->assertEquals(TRUE, \financialYear\FinancialYearLib::getFirstOpenAccrual()->empty(), 'basculé en trésorerie, il ne l\'est plus');

	}

	private function openCash(): void {

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		// Tous les exercices ouverts, lus et non nommés par année : un seul resté à l'engagement
		// suffit à FinancialYearLib::getFirstOpenAccrual().
		foreach(\financialYear\FinancialYearLib::getOpenFinancialYears() as $eFinancialYear) {

			if($eFinancialYear['accountingType'] !== \financialYear\FinancialYear::ACCRUAL) {
				continue;
			}

			if(\financialYear\AccountingTypeLib::requalify($eFinancialYear, \financialYear\FinancialYear::CASH) === FALSE) {
				throw new \Exception('l\'exercice '.$eFinancialYear['id'].' du décor reste à l\'engagement');
			}

		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	private function build(array $input, ThirdParty $eThirdParty = new ThirdParty()): ThirdParty {

		$eThirdParty->build(array_keys($input), $input, new \PropertyList($eThirdParty->exists() ? 'update' : 'create'));

		return $eThirdParty;

	}

	private function createThirdParty(string $name, array $input): ThirdParty {

		$eThirdParty = new ThirdParty();
		$eThirdParty->build(['name', ...array_keys($input)], ['name' => $name] + $input);

		ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	private function createAccount(string $class): void {

		$eAccount = new \account\Account([
			'financialYear' => $this->findFinancialYearByYear('2026'),
			'class' => $class,
			'description' => 'TEST compte '.$class,
			'custom' => TRUE,
			'visible' => TRUE,
			'status' => \account\Account::ACTIVE,
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		\account\AccountLib::create($eAccount);

	}

}
?>
