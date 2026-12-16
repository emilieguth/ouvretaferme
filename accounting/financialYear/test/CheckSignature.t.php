<?php
namespace financialYear;

/**
 * La signature d'une coche « j'ai vérifié » : ClosingLib::getCheckSignature() et
 * hasSignatureChanged().
 *
 * Ces deux fonctions décident si une vérification déclarée par l'utilisateur reste valable. Elles
 * ne font aucune requête : le point leur arrive tel que getChecks() l'a construit. Le test les
 * prend donc en mémoire, ce qui permet de fixer la tolérance voulue — grossière — plutôt que de
 * constater ce que rend la donnée du jour.
 *
 * Lancement : dev/test package=financialYear file=CheckSignature
 */
class CheckSignatureTest extends \Test {

	private function balance(string $accountLabel, float $debit = 0.0, float $credit = 0.0): array {

		return [$accountLabel => [
			'account' => mb_substr($accountLabel, 0, 3),
			'accountDetail' => $accountLabel,
			'debit' => $debit,
			'credit' => $credit,
			'accountLabel' => 'Compte',
		]];

	}

	/**
	 * Un montant affiché fait foi : c'est le chiffre que l'utilisateur a lu et confronté à sa pièce.
	 */
	public function testAmountLeads(): void {

		$signature = ClosingLib::getCheckSignature([
			'amount' => 4230.30,
			'balances' => $this->balance('51200000', debit: 4121.05)
				+ $this->balance('51210000', debit: 109.25),
		]);

		$this->assertEquals(4230, $signature['total'], 'le total suit le montant affiché, arrondi à l\'euro');
		$this->assertEquals(2, $signature['lines'], 'et compte les lignes montrées');

	}

	/**
	 * La tolérance voulue : les centimes ne font pas sauter une coche.
	 *
	 * Une signature au centime obligerait l'utilisateur à revalider ses points au moindre
	 * ajustement, et la coche perdrait son seul intérêt — tenir entre deux séances de travail.
	 */
	public function testCentsDoNotBreakTheCheck(): void {

		$avant = ClosingLib::getCheckSignature(['amount' => 4230.30, 'balances' => []]);
		$apres = ClosingLib::getCheckSignature(['amount' => 4230.47, 'balances' => []]);

		$this->assertEquals($avant, $apres, 'dix-sept centimes ne font pas sauter la coche');
		$this->assertFalse(ClosingLib::hasSignatureChanged($avant, $apres), 'et rien n\'est signalé');

		// Un euro, en revanche, fait bouger le chiffre que l'utilisateur a lu
		$apres = ClosingLib::getCheckSignature(['amount' => 4231.30, 'balances' => []]);

		$this->assertDiffer($avant, $apres, 'un euro fait sauter la coche');
		$this->assertTrue(ClosingLib::hasSignatureChanged($avant, $apres), 'et il est signalé');

	}

	/** Les tiers anciens (bout 38) : une ligne par tiers, et ce qui dépasse comme montant, la ligne n'ayant ni débit ni crédit. */
	public function testOverdueThirdPartiesCount(): void {

		$avant = ClosingLib::getCheckSignature(['overdueThirdParties' => [
			['name' => 'A', 'balance' => 900.00, 'overdue' => 720.00],
		]]);

		$this->assertEquals(['total' => 720, 'lines' => 1], $avant, 'un tiers, 720 en retard');

		$apres = ClosingLib::getCheckSignature(['overdueThirdParties' => [
			['name' => 'A', 'balance' => 900.00, 'overdue' => 720.00],
			['name' => 'B', 'balance' => 500.00, 'overdue' => 500.00],
		]]);

		$this->assertTrue(ClosingLib::hasSignatureChanged($avant, $apres), 'un tiers de plus fait sauter la coche');

		$apres = ClosingLib::getCheckSignature(['overdueThirdParties' => [
			['name' => 'A', 'balance' => 900.00, 'overdue' => 600.00],
		]]);

		$this->assertTrue(ClosingLib::hasSignatureChanged($avant, $apres), 'un retard qui change aussi');

	}

	/**
	 * La part privée : passer ses écritures ne fait pas tomber la coche, le solde lu étant celui d'avant
	 * la part ; une charge qui bouge ou qui apparaît la fait tomber.
	 */
	public function testPrivateShares(): void {

		$avant = ClosingLib::getCheckSignature(['privateShares' => [
			'60614000' => ['total' => 1389.25, 'current' => 1389.25],
		]]);

		$this->assertEquals(['total' => 1389, 'lines' => 1], $avant, 'une charge, son solde');

		$apres = ClosingLib::getCheckSignature(['privateShares' => [
			'60614000' => ['total' => 1389.25, 'current' => 1111.40],
		]]);

		$this->assertFalse(ClosingLib::hasSignatureChanged($avant, $apres), 'la part passée ne change rien');

		$apres = ClosingLib::getCheckSignature(['privateShares' => [
			'60614000' => ['total' => 1389.25, 'current' => 1389.25],
			'62600000' => ['total' => 32.96, 'current' => 32.96],
		]]);

		$this->assertTrue(ClosingLib::hasSignatureChanged($avant, $apres), 'une charge de plus fait sauter la coche');

	}

	/**
	 * Un compte qui apparaît ou disparaît change la vérification même si le total ne bouge pas :
	 * l'utilisateur a confronté une liste, pas seulement une somme.
	 */
	public function testALineAppearing(): void {

		$avant = ClosingLib::getCheckSignature([
			'amount' => 1000.0,
			'balances' => $this->balance('51200000', debit: 1000.0),
		]);

		$apres = ClosingLib::getCheckSignature([
			'amount' => 1000.0,
			'balances' => $this->balance('51200000', debit: 1000.0)
				+ $this->balance('51210000', debit: 500.0, credit: 500.0),
		]);

		$this->assertDiffer($avant, $apres, 'une ligne de plus fait sauter la coche');

		$this->assertTrue(ClosingLib::hasSignatureChanged($avant, $apres), 'le changement de liste est vu');

	}

	/**
	 * Sans montant affiché — comptes de TVA, cotisations sociales — la signature somme les lignes.
	 * Le chiffre obtenu n'a aucun sens comptable, et n'a pas à en avoir : il ne sert qu'à détecter
	 * un changement, jamais à être montré.
	 */
	public function testWithoutDisplayedAmount(): void {

		$avant = ClosingLib::getCheckSignature([
			'balances' => $this->balance('44566000', debit: 2892.81, credit: 4677.58),
		]);

		$this->assertEquals(-1785, $avant['total'], 'la somme des lignes tient lieu de total');

		$apres = ClosingLib::getCheckSignature([
			'balances' => $this->balance('44566000', debit: 2892.81, credit: 4877.58),
		]);

		$this->assertDiffer($avant, $apres, 'un mouvement de 200 € fait sauter la coche');

	}

	/** Une collection d'écritures se signe par son nombre : c'est ce que le point annonce. */
	public function testCollectionCount(): void {

		$signature = ClosingLib::getCheckSignature([
			'cOperation' => new \Collection([new \AnonymousElement(['id' => 1]), new \AnonymousElement(['id' => 2])]),
		]);

		$this->assertEquals(2, $signature['lines'], 'deux écritures');
		$this->assertEquals(NULL, $signature['total'], 'aucun montant à retenir');

	}

	/** Les FNP et FAE proposées (bout 39a) : une ligne par pièce, et le TTC comme montant, un avoir en négatif. */
	public function testAccrualCandidatesCount(): void {

		$avant = ClosingLib::getCheckSignature(['candidates' => [
			['family' => 'fnp', 'amountIncludingVat' => 120.00],
		]]);

		$this->assertEquals(['total' => 120, 'lines' => 1], $avant, 'une pièce, 120 TTC');

		$apres = ClosingLib::getCheckSignature(['candidates' => [
			['family' => 'fnp', 'amountIncludingVat' => 120.00],
			['family' => 'fnp', 'amountIncludingVat' => -30.00],
		]]);

		$this->assertEquals(['total' => 90, 'lines' => 2], $apres, 'un avoir de plus, en moins');
		$this->assertTrue(ClosingLib::hasSignatureChanged($avant, $apres), 'et il fait sauter la coche');

	}

	/**
	 * Un point sans aucun chiffre — le rappel FNP/FAE sans candidate — a une signature constante,
	 * donc une coche qui ne périme jamais. C'est voulu : rien ne peut y changer.
	 */
	public function testStaticCheckNeverExpires(): void {

		$signature = ClosingLib::getCheckSignature(['title' => 'Enregistrer vos FNP et FAE']);

		$this->assertEquals(['total' => NULL, 'lines' => 0], $signature, 'signature vide');
		$this->assertFalse(ClosingLib::hasSignatureChanged($signature, $signature), 'jamais périmée');

	}

	/**
	 * L'ordre des clés ne compte pas.
	 *
	 * La signature relue de la base revient dans son ordre de stockage, qui n'est pas celui que
	 * produit getCheckSignature(). Or === sur deux tableaux exige le même ordre de clés : sans tri
	 * préalable, aucune coche n'aurait jamais paru valide, et chaque point serait revenu à
	 * l'affichage avec un message de changement portant sur des chiffres identiques.
	 *
	 * Défaut vu en vrai, sur une structure : {"lines": 0, "total": 1011} relu de la base contre
	 * ['total' => 1011, 'lines' => 0] calculé.
	 */
	public function testKeyOrderDoesNotMatter(): void {

		$relu = ['lines' => 0, 'total' => 1011];
		$calcule = ['total' => 1011, 'lines' => 0];

		$this->assertFalse(ClosingLib::hasSignatureChanged($relu, $calcule), 'même signature dans un autre ordre');

		// Et un vrai changement reste détecté malgré l'ordre différent
		$this->assertTrue(ClosingLib::hasSignatureChanged(['lines' => 0, 'total' => 1011], ['total' => 2000, 'lines' => 0]), 'un changement reste vu');

	}

	/**
	 * Le cas qui donne sa valeur à la coche : deux mouvements qui se compensent exactement.
	 *
	 * La signature grossière les laisse passer, et c'est le prix assumé de la tolérance. Le test
	 * l'énonce pour que personne ne croie le contraire en lisant le code.
	 */
	public function testCompensatingChangesSlipThrough(): void {

		$avant = ClosingLib::getCheckSignature([
			'balances' => $this->balance('51200000', debit: 1000.0)
				+ $this->balance('51210000', debit: 500.0),
		]);

		$apres = ClosingLib::getCheckSignature([
			'balances' => $this->balance('51200000', debit: 1100.0)
				+ $this->balance('51210000', debit: 400.0),
		]);

		$this->assertEquals($avant, $apres, 'deux mouvements qui se compensent passent au travers');

	}

}
?>
