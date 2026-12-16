<?php
namespace overview;

/**
 * Chaque racine de `SigLib::ACCOUNTS` tombe dans la catégorie que lui donne le plan comptable, et une seule
 * fois : le résultat net des SIG est celui des classes 6 et 7 lues dans les écritures, au centime.
 *
 * Chaque cas mesure `compute()` avant et après une écriture d'un seul compte, et lit la différence : tous les
 * cas et les quatre régimes écrivent sur le même exercice, chacun trouve donc les écritures des précédents. Rien
 * ne dépend du régime ni de la TVA, ce que la boucle de `eachRegime()` prouve plutôt que de le supposer.
 *
 * Lancement : dev/test package=overview file=SigAccounts
 */
class SigAccountsTest extends \preaccounting\FecFixtureTest {

	public function testEachAccountFallsInItsCategory(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			// Un rabais obtenu sur des achats de marchandises baisse leur coût, un rabais accordé baisse la production vendue
			$this->assertMoves('6090', \journal\Operation::CREDIT, [SigLib::COUT_ACHAT_MARCHANDISES => -100.0, SigLib::RESULTAT_NET => 100.0], $label);
			$this->assertMoves('7090', \journal\Operation::DEBIT, [SigLib::PRODUCTION_VENDUE => -100.0, SigLib::EBE => -100.0, SigLib::RESULTAT_NET => -100.0], $label);
			$this->assertMoves('6810', \journal\Operation::DEBIT, [SigLib::DOTATIONS_AMORTISSEMENTS_PROVISIONS => 100.0, SigLib::EBE => 0.0, SigLib::RESULTAT_EXPLOITATION => -100.0], $label);
			$this->assertMoves('6030', \journal\Operation::DEBIT, [SigLib::MP_APPROVISIONNEMENTS_CONSOMMES => 100.0, SigLib::RESULTAT_NET => -100.0], $label);
			$this->assertMoves('6080', \journal\Operation::DEBIT, [SigLib::MP_APPROVISIONNEMENTS_CONSOMMES => 100.0, SigLib::RESULTAT_NET => -100.0], $label);
			$this->assertMoves('7872', \journal\Operation::CREDIT, [SigLib::PRODUITS_EXCEPTIONNELS => 100.0, SigLib::RESULTAT_EXPLOITATION => 0.0, SigLib::RESULTAT_NET => 100.0], $label);
			$this->assertMoves('7866', \journal\Operation::CREDIT, [SigLib::PRODUITS_FINANCIERS => 100.0, SigLib::AUTRES_PRODUITS_EXPLOITATION => 0.0, SigLib::RESULTAT_EXPLOITATION => 0.0, SigLib::RCAI => 100.0], $label);
			$this->assertMoves('6866', \journal\Operation::DEBIT, [SigLib::CHARGES_FINANCIERES => 100.0, SigLib::RESULTAT_EXPLOITATION => 0.0, SigLib::RESULTAT_NET => -100.0], $label);
			$this->assertMoves('747', \journal\Operation::CREDIT, [SigLib::SUBVENTIONS_EXPLOITATION => 0.0, SigLib::EBE => 0.0, SigLib::AUTRES_PRODUITS_EXPLOITATION => 100.0, SigLib::RESULTAT_EXPLOITATION => 100.0], $label);
			$this->assertMoves('6000', \journal\Operation::DEBIT, [SigLib::MP_APPROVISIONNEMENTS_CONSOMMES => 100.0, SigLib::RESULTAT_NET => -100.0], $label);
			$this->assertMoves('7000', \journal\Operation::CREDIT, [SigLib::PRODUCTION_VENDUE => 100.0, SigLib::RESULTAT_NET => 100.0], $label);
			$this->assertMoves('6036', \journal\Operation::DEBIT, [SigLib::COUT_ACHAT_MARCHANDISES => 100.0, SigLib::MP_APPROVISIONNEMENTS_CONSOMMES => 0.0, SigLib::RESULTAT_NET => -100.0], $label);
			$this->assertMoves('6420', \journal\Operation::DEBIT, [SigLib::REMUNERATIONS => 100.0, SigLib::RESULTAT_NET => -100.0], $label);
			$this->assertMoves('6400', \journal\Operation::DEBIT, [SigLib::REMUNERATIONS => 100.0, SigLib::RESULTAT_NET => -100.0], $label);
			$this->assertMoves('6813', \journal\Operation::DEBIT, [SigLib::DOTATIONS_AMORTISSEMENTS_PROVISIONS => 100.0, SigLib::RESULTAT_NET => -100.0], $label);
			$this->assertMoves('7900', \journal\Operation::CREDIT, [SigLib::REPRISE_AMORTISSEMENTS_PROVISIONS_TRANSFERTS => 100.0, SigLib::RESULTAT_NET => 100.0], $label);
			$this->assertMoves('7960', \journal\Operation::CREDIT, [SigLib::PRODUITS_FINANCIERS => 100.0, SigLib::AUTRES_PRODUITS_EXPLOITATION => 0.0, SigLib::RESULTAT_NET => 100.0], $label);
			$this->assertMoves('7970', \journal\Operation::CREDIT, [SigLib::PRODUITS_EXCEPTIONNELS => 100.0, SigLib::RESULTAT_NET => 100.0], $label);

			// Toute la classe 79 hors 796 et 797 reste avec les reprises, un compte ouvert à la main comme les autres
			$this->assertMoves('7910', \journal\Operation::CREDIT, [SigLib::REPRISE_AMORTISSEMENTS_PROVISIONS_TRANSFERTS => 100.0, SigLib::RESULTAT_EXPLOITATION => 100.0], $label);
			$this->assertMoves('7980', \journal\Operation::CREDIT, [SigLib::REPRISE_AMORTISSEMENTS_PROVISIONS_TRANSFERTS => 100.0, SigLib::RESULTAT_EXPLOITATION => 100.0], $label);

			// Les fonds dédiés d'une association se lisent en exploitation, sous l'EBE et hors de l'impôt
			$this->assertMoves('6894', \journal\Operation::DEBIT, [SigLib::DOTATIONS_AMORTISSEMENTS_PROVISIONS => 100.0, SigLib::EBE => 0.0, SigLib::IMPOTS_BENEFICES => 0.0, SigLib::RESULTAT_EXPLOITATION => -100.0], $label);
			$this->assertMoves('7894', \journal\Operation::CREDIT, [SigLib::REPRISE_AMORTISSEMENTS_PROVISIONS_TRANSFERTS => 100.0, SigLib::EBE => 0.0, SigLib::IMPOTS_BENEFICES => 0.0, SigLib::RESULTAT_EXPLOITATION => 100.0], $label);

			// Toutes les écritures des cas précédents et du décor : une racine lue deux fois ou par aucune catégorie
			// éloigne le résultat net des SIG de celui des comptes
			$eFinancialYear = $this->getFinancialYear();
			$this->assertEquals($this->getResult($eFinancialYear), round($this->compute($eFinancialYear)[SigLib::RESULTAT_NET], 2), $label.' : le résultat net des SIG est celui des classes 6 et 7');

		});

	}

	/**
	 * Une écriture de 100 € sur ce compte déplace chaque catégorie attendue de son montant. Les catégories
	 * attendues à zéro sont celles que le compte ne doit pas toucher.
	 */
	private function assertMoves(string $class, string $type, array $expected, string $label): void {

		$eFinancialYear = $this->getFinancialYear();

		$before = $this->compute($eFinancialYear);

		$this->openAccount($class, 'Compte '.$class.' du décor');

		\journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => $class,
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'date' => \Clock::date(),
			'paymentDate' => NULL,
			'description' => 'TEST '.$class,
			'document' => 'TEST-'.$class,
			'amount' => 100.0,
			'type' => $type,
			'vatRate' => 0,
		]);

		$after = $this->compute($eFinancialYear);

		foreach($expected as $category => $amount) {
			$this->assertEquals($amount, round($after[$category] - $before[$category], 2), $label.' : '.$class.' déplace '.$category.' de '.$amount);
		}

	}

	/**
	 * Le résultat lu dans les écritures elles-mêmes, sans passer par les catégories : les produits de classe 7
	 * moins les charges de classe 6, impôt sur les bénéfices compris.
	 */
	private function getResult(\financialYear\FinancialYear $eFinancialYear): float {

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'amount', 'type'])
			->where('date BETWEEN '.\journal\Operation::model()->format($eFinancialYear['startDate']).' AND '.\journal\Operation::model()->format($eFinancialYear['endDate']))
			->where('accountLabel LIKE "6%" OR accountLabel LIKE "7%"')
			->getCollection();

		$result = 0.0;

		foreach($cOperation as $eOperation) {
			$credit = ($eOperation['type'] === \journal\Operation::CREDIT) ? $eOperation['amount'] : -$eOperation['amount'];
			$result += $credit;
		}

		return round($result, 2);

	}

	/**
	 * Un exercice sans écriture rend un tableau vide, que l'archive lit déjà comme des zéros.
	 */
	private function compute(\financialYear\FinancialYear $eFinancialYear): array {

		$values = SigLib::compute($eFinancialYear);

		if($values === []) {
			return array_fill_keys(SigLib::ACCOUNTS_ORDER, 0.0);
		}

		return array_map(floatval(...), $values);

	}

	/**
	 * L'assujettissement écrit sans `build()` : le test pose l'état dont il a besoin, que le formulaire de la
	 * configuration n'a pas à valider ici, et `AccountingTest::setUp()` a retiré l'historique qui primerait sur lui.
	 */
	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

	}

}
?>
