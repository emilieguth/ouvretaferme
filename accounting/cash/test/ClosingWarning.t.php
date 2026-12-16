<?php
namespace cash;

/**
 * L'avertissement posé sur la carte de clôture d'un cahier de caisse.
 *
 * Le mécanisme qu'il protège : `CashLib::create()` refuse toute opération dont la date satisfait
 * `Register::isClosedByDate()`, c'est-à-dire `date <= closedAt`, et il la refuse par une exception,
 * pas par un message. Une fois le cahier clôturé au dernier jour d'un exercice, l'écart de caisse
 * ne peut donc plus y être daté. Or le point « caisse » de la clôture d'exercice exige précisément
 * un `closedAt` supérieur ou égal à cette date : sans avertissement, le produit conduit l'utilisateur
 * à fermer lui-même la porte du comptage, puis lui demande de compter.
 *
 * Mesuré le 2026-08-23 sur les 427 bases exploitables : 34 cahiers actifs sont déjà clôturés au-delà
 * de la fin d'un exercice ouvert. Le cas n'est pas théorique.
 *
 * Le test vise les deux méthodes extraites plutôt que `getClosing()` elle-même : celle-ci commence par
 * `canWrite()`, qui interroge `Structure::getConnected()->canManageAccounting()` et rend faux sans utilisateur
 * connecté. Mesuré : la carte entière était vide, et les quatre cas négatifs passaient pour de bonnes
 * raisons apparentes. C'est ce qui a motivé l'extraction.
 *
 * Rien n'est écrit ni lu en base : `getClosingFinancialYear()` ne travaille que sur le cahier et sur
 * la collection d'exercices que la page lui a posée.
 *
 * Lancement : dev/test package=cash file=ClosingWarning
 */
class ClosingWarningTest extends \account\AccountingTest {

	private const END_DATE = '2025-12-31';

	/**
	 * Une clôture qui tombe pile sur le dernier jour d'un exercice ouvert avertit.
	 */
	public function testClosingOnTheLastDayWarns(): void {

		$warning = $this->render(self::END_DATE, \payment\MethodLib::CASH, [self::END_DATE]);

		$this->assertTrue($warning !== '', 'la clôture pile sur la fin d\'exercice avertit');

	}

	/**
	 * Une clôture qui va au-delà avertit aussi : c'est le cas le plus courant, un cahier mensuel
	 * clôturant janvier alors que l'exercice s'est terminé en décembre.
	 */
	public function testClosingBeyondTheLastDayWarns(): void {

		$warning = $this->render('2026-01-31', \payment\MethodLib::CASH, [self::END_DATE]);

		$this->assertTrue($warning !== '', 'la clôture au-delà de la fin d\'exercice avertit');

		$eFinancialYear = TestClosingWarningUi::financialYear($this->register(\payment\MethodLib::CASH), '2026-01-31');

		$this->assertEquals(self::END_DATE, $eFinancialYear['endDate'], 'et l\'exercice retenu reste celui qui se termine avant');

	}

	/**
	 * Deux exercices ouverts se terminent avant la clôture : celui qui est nommé est le plus ancien,
	 * parce que c'est lui qui perd le plus. Le cas arrive dès qu'une structure a pris du retard.
	 */
	public function testTheOldestFinancialYearIsNamed(): void {

		$eRegister = $this->register(\payment\MethodLib::CASH, ['2024-12-31', self::END_DATE]);

		$eFinancialYear = TestClosingWarningUi::financialYear($eRegister, '2026-06-30');

		$this->assertEquals('2024-12-31', $eFinancialYear['endDate'], 'le plus ancien exercice est celui qui est retenu, pas le plus récent');

	}

	/**
	 * Un cahier de chèques ou de carte n'a pas d'écart de caisse à constater : le produit n'y offre
	 * même pas le bouton, `acceptUpdateBalance()` exigeant le moyen de paiement en espèces. L'avertir
	 * reviendrait à lui demander un geste qui n'existe pas pour lui.
	 */
	public function testANonCashRegisterDoesNotWarn(): void {

		$warning = $this->render(self::END_DATE, \payment\MethodLib::CHECK, [self::END_DATE]);

		$this->assertEquals('', $warning, 'pas d\'avertissement sur un cahier de chèques');

	}

	/**
	 * Rien ne se termine dans la période close : l'exercice ouvert va au-delà de la clôture, le
	 * comptage restera possible après elle.
	 */
	public function testAFinancialYearEndingLaterDoesNotWarn(): void {

		$warning = $this->render(self::END_DATE, \payment\MethodLib::CASH, ['2026-06-30']);

		$this->assertEquals('', $warning, 'pas d\'avertissement quand l\'exercice déborde la clôture');

	}

	/**
	 * Aucun exercice ouvert du tout : le cas d'un cahier de caisse tenu sans comptabilité, qui existe
	 * pour de bon. Mesuré le 2026-08-23 : 187 bases tiennent un cahier, 157 seulement ont aussi un
	 * exercice.
	 */
	public function testNoOpenFinancialYearDoesNotWarn(): void {

		$warning = $this->render(self::END_DATE, \payment\MethodLib::CASH, []);

		$this->assertEquals('', $warning, 'pas d\'avertissement sans exercice ouvert');

	}

	/**
	 * Le cas de la page qui n'a rien posé. La propriété est lue avec un défaut, une propriété absente
	 * ne doit donc rien lever : c'est ce qui arriverait à un autre appelant de `getClosing()`.
	 */
	public function testAMissingPropertyDoesNotThrow(): void {

		$eRegister = $this->register(\payment\MethodLib::CASH);
		$eRegister->offsetUnset('cFinancialYearOpen');

		$eFinancialYear = TestClosingWarningUi::financialYear($eRegister, self::END_DATE);

		$this->assertEquals(TRUE, $eFinancialYear->empty(), 'aucun exercice retenu, et aucune erreur');

	}

	/**
	 * Contrôle du contrôle. Les quatre cas négatifs ci-dessus rendent une chaîne vide, ce que rendrait
	 * aussi une méthode qui aurait cessé de produire quoi que ce soit. Le cas positif minimal doit
	 * donc produire, et la sélection doit désigner l'exercice attendu.
	 */
	public function testTheSelectionFindsWhatItShould(): void {

		$eRegister = $this->register(\payment\MethodLib::CASH);

		$eFinancialYear = TestClosingWarningUi::financialYear($eRegister, self::END_DATE);

		$this->assertEquals(FALSE, $eFinancialYear->empty(), 'la sélection trouve l\'exercice');
		$this->assertEquals(self::END_DATE, $eFinancialYear['endDate'], 'et c\'est bien celui qui se termine à cette date');

	}

	/**
	 * Rend l'avertissement pour une date de clôture, un moyen de paiement et une liste de fins
	 * d'exercices ouverts.
	 */
	private function render(string $closeDate, string $methodFqn, array $endDates): string {

		$eRegister = $this->register($methodFqn, $endDates);

		$eFinancialYear = TestClosingWarningUi::financialYear($eRegister, $closeDate);

		return $eFinancialYear->empty() ? '' : strip_tags(TestClosingWarningUi::warning($eRegister, $eFinancialYear, $closeDate)['text']);

	}

	/**
	 * Un cahier monté en mémoire plutôt que lu sur la structure de référence : ce qui décide de
	 * l'avertissement, c'est son moyen de paiement et les exercices que la page lui a posés, et les
	 * cahiers de la structure bougent au gré des essais manuels.
	 */
	private function register(string $methodFqn, array $endDates = [self::END_DATE]): Register {

		$cFinancialYearOpen = new \Collection();

		// La page les rend triés du plus récent au plus ancien : l'UI prend le dernier de ceux qui se
		// terminent dans la période close, donc le tri fait partie de ce qu'on reproduit.
		rsort($endDates);

		foreach($endDates as $endDate) {

			$cFinancialYearOpen[] = new \financialYear\FinancialYear([
				'startDate' => date('Y-m-d', strtotime($endDate.' - 1 year + 1 day')),
				'endDate' => $endDate,
				'status' => \financialYear\FinancialYear::OPEN,
			]);

		}

		return new Register([
			'id' => 0,
			'status' => Register::ACTIVE,
			'closedAt' => '2025-11-30',
			'balance' => 834.50,
			'operations' => 12,
			'paymentMethod' => new \payment\Method(['fqn' => $methodFqn]),
			'transactionWaitingDate' => NULL,
			'cFinancialYearOpen' => $cFinancialYearOpen,
			'isCashReceipts' => FALSE,
		]);

	}

}

/**
 * Les deux méthodes visées sont `protected static` : elles le sont parce qu'elles n'ont rien à faire
 * hors de la carte de clôture, et les rendre publiques pour un test l'annoncerait à tort comme un
 * point d'entrée. Cette classe fille les rouvre pour le test seul.
 */
class TestClosingWarningUi extends \cash\CashUi {

	public static function financialYear(\cash\Register $eRegister, string $closeDate): \financialYear\FinancialYear {
		return self::getClosingFinancialYear($eRegister, $closeDate);
	}

	public static function warning(\cash\Register $eRegister, \financialYear\FinancialYear $eFinancialYear, string $closeDate): array {
		return self::getClosingWarning($eRegister, $eFinancialYear, $closeDate);
	}

}
?>
