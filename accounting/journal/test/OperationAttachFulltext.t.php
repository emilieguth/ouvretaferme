<?php
namespace journal;

/**
 * La liste que propose le rattachement d'une écriture à une opération bancaire, sortie
 * d'OperationAttach parce qu'elle seule lit une opération qu'elle ne pose pas : la recherche passe
 * par l'index plein texte, que MySQL ne remplit qu'au commit. Elle reste donc sur une structure qui
 * porte des opérations bancaires déjà indexées, tant que le décor n'en a pas.
 *
 * Lancement : dev/test package=journal file=OperationAttachFulltext
 */
class OperationAttachFulltextTest extends \bank\BankFixtureTest {

	const STRUCTURE = 7;

	/** Le compte de la charge rattachée. */
	private const ACCOUNT_CHARGE = '627';

	/**
	 * Ce que le rattachement lit sans le poser : l'exercice ouvert, le journal des opérations diverses
	 * où la charge s'écrit, et les deux comptes du plan que la charge et sa contrepartie de banque prennent.
	 */
	private function requireAttachDecor(): bool {

		return (
			$this->requireAccount(\account\AccountSetting::BANK_ACCOUNT_CLASS) and
			$this->requireAccount(self::ACCOUNT_CHARGE) and
			$this->assertTrue(JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)->notEmpty(), 'la structure '.static::STRUCTURE.' porte le journal des opérations diverses')
		);

	}

	/**
	 * Une opération bancaire libre de l'exercice, et un mot de son libellé assez long pour être indexé.
	 *
	 * @return array{0: \bank\Cashflow, 1: string}
	 */
	private function findIndexedCashflow(\financialYear\FinancialYear $eFinancialYear): array {

		$cCashflow = \bank\Cashflow::model()
			->select(\bank\Cashflow::getSelection())
			->join(OperationCashflow::model(), 'm1.id = m2.cashflow', 'LEFT')
			->where('m2.cashflow IS NULL')
			->whereStatus(\bank\Cashflow::WAITING)
			->where('m1.memo IS NOT NULL')
			->whereDate('>=', $eFinancialYear['startDate'])
			->whereDate('<=', $eFinancialYear['endDate'])
			// L'identifiant départage : trier par la seule date laisse les opérations d'un même jour
			// dans un ordre que MySQL ne garantit pas, et le test n'éprouvait alors pas deux fois le
			// même jeu d'une exécution à l'autre
			->sort(['date' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection(0, 20);

		foreach($cCashflow as $eCashflow) {

			$words = array_filter(
				preg_split('/\s+/', $eCashflow->getMemo()),
				fn($word) => mb_strlen($word) > 5 and ctype_alpha($word)
			);

			foreach($words as $word) {

				$search = mb_strtolower($word);

				/**
				 * Un mot trop courant sature la fenêtre de MAX_FOR_ATTACH, et l'opération choisie
				 * tombe alors dehors sans que rien ne dise laquelle : les deux requêtes trient par
				 * date seule, et vingt-deux opérations du même jour ne ressortent pas dans le même
				 * ordre d'une exécution à l'autre.
				 *
				 * Mesuré le 05/09/2026 sur la structure 7 : « virement », premier mot long de tous
				 * ces libellés, rend 336 correspondances pour vingt places. Le test a été vert
				 * jusqu'à ce que le jeu de dev dépasse vingt opérations le même jour.
				 *
				 * Le mot retenu est donc le premier assez discriminant pour que la fenêtre tienne
				 * tout : la présence de l'opération devient alors une vraie vérification, et non
				 * un tirage.
				 */
				if(\bank\CashflowLib::getForAttachQuery($search, $eFinancialYear)->count() >= \bank\BankSetting::MAX_FOR_ATTACH) {
					continue;
				}

				return [$eCashflow, $search];

			}

		}

		return [new \bank\Cashflow(), ''];

	}

	/**
	 * La liste proposée au rattachement ne retient que les opérations bancaires disponibles.
	 *
	 * Le test ne pose pas son opération bancaire, et il ne le peut pas : la recherche passe par un
	 * index fulltext MySQL, qui n'indexe pas les lignes d'une transaction non commitée. Mesuré, une
	 * opération créée dans le test ne remonte jamais. Il prend donc une opération existante dont le
	 * libellé porte un mot indexable, et le dit franchement s'il n'en trouve pas : un échec nommé, pas
	 * une exception qui emporterait tous les fichiers suivants.
	 */
	public function testAttachQueryKeepsOnlyAttachableCashflows(): void {

		if($this->requireAttachDecor() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();

		[$eCashflowIndexed, $search] = $this->findIndexedCashflow($eFinancialYear);

		if($this->assertTrue($eCashflowIndexed->notEmpty(), 'la structure '.static::STRUCTURE.' porte une opération bancaire libre au libellé indexable sur son exercice ouvert, que ce test ne peut pas poser') === FALSE) {
			return;
		}

		$cCashflow = \bank\CashflowLib::getForAttachQuery($search, $eFinancialYear);
		$this->assertTrue($cCashflow->notEmpty(), 'des opérations bancaires sont proposées');
		$this->assertTrue($cCashflow->offsetExists($eCashflowIndexed['id']), 'une opération bancaire en attente est proposée');
		$this->assertTrue($cCashflow->count() <= \bank\BankSetting::MAX_FOR_ATTACH, 'la liste est bornée');

		foreach($cCashflow as $eCashflow) {
			$this->assertEquals(\bank\Cashflow::WAITING, $eCashflow['status'], 'opération bancaire #'.$eCashflow['id'].' en attente');
			$this->assertEquals(0, OperationCashflow::model()->whereCashflow($eCashflow['id'])->count(), 'opération bancaire #'.$eCashflow['id'].' sans écriture rattachée');
		}

		// Une fois rattachée, elle sort de la liste.
		$eCashflowFirst = \bank\CashflowLib::getById($eCashflowIndexed['id']);
		\bank\CashflowLib::getImportData($eCashflowFirst);

		$eOperation = HistoryFixtureTest::operations($eFinancialYear, [
			[self::ACCOUNT_CHARGE, Operation::DEBIT, round(abs($eCashflowFirst['amount']), 2)],
		], $eCashflowFirst['date'])->first();
		\bank\CashflowLib::attach($eCashflowFirst, OperationLib::getOperationsForAttach([$eOperation['id']]), HistoryFixtureTest::thirdParty('Tiers du rattachement '.uniqid()));

		$cCashflow = \bank\CashflowLib::getForAttachQuery($search, $eFinancialYear);
		$this->assertFalse($cCashflow->offsetExists($eCashflowIndexed['id']), 'une opération bancaire déjà rattachée sort de la liste');

	}

}
?>
