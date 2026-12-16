<?php
namespace quotation;

/**
 * Le calendrier des relevés de prix : validité d'un prix, fenêtre de rétention du
 * détail quotidien.
 *
 * Test purement unitaire : aucune base. Les fonctions qui lisent l'horloge sont
 * testées par leurs invariants — écart entre deux dates, appartenance à une
 * fenêtre — et non par une date figée, qui périmerait le test au premier passage
 * de mois.
 *
 * Lancement : dev/test package=quotation file=Calendar
 */
class CalendarTest extends \Test {

	/**
	 * Un prix vaut VALIDITY_MONTHS mois. La date rendue est celle de l'expiration,
	 * calculée depuis le jour de saisie et non depuis le début du mois.
	 */
	public function testValidityRunsFromTheDayOfEntry(): void {

		$this->assertEquals($this->addMonths(2026, 3, 15), SuggestionLib::getValidUntil('2026-03-15'), 'des mois pleins');
		$this->assertEquals($this->addMonths(2025, 11, 10), SuggestionLib::getValidUntil('2025-11-10'), 'le passage d\'année ne change rien');

		// Sans argument, la validité part d'aujourd'hui : on vérifie l'écart, pas la
		// date, pour que le test survive à demain.
		$from = new \DateTime('today');
		$until = new \DateTime(SuggestionLib::getValidUntil());

		$this->assertEquals(
			$from->modify('+'.QuotationSetting::VALIDITY_MONTHS.' month')->format('Y-m-d'),
			$until->format('Y-m-d'),
			'par défaut, la validité court depuis aujourd\'hui'
		);

	}

	/**
	 * L'échéance de l'e-mail mensuel se compte depuis le dernier envoi, jamais sur
	 * le numéro du mois : quelqu'un qui accepte l'envoi en février avec une
	 * fréquence trimestrielle reçoit le premier document le 1er mars, et non en
	 * avril. C'est aussi ce qui rend le cron rejouable — un second passage le même
	 * jour ne réécrit à personne.
	 */
	public function testMonthlyMailIsDueFromTheLastSending(): void {

		$configuration = fn(?string $sentAt, string $frequency) => new \quotation\Configuration([
			'quotationAlertAt' => $sentAt,
			'quotationAlert' => $frequency,
		]);

		// Jamais écrit : le premier passage sert tout le monde, quelle que soit la
		// fréquence choisie.
		$this->assertTrue(AlertLib::isDue($configuration(NULL, \quotation\Configuration::QUARTERLY), '2026-03-01'));

		// Mensuel : le mois suivant, pas le jour suivant.
		$this->assertFalse(AlertLib::isDue($configuration('2026-03-01', \quotation\Configuration::MONTHLY), '2026-03-01'), 'le cron rejoué le même jour ne réécrit pas');
		$this->assertTrue(AlertLib::isDue($configuration('2026-03-01', \quotation\Configuration::MONTHLY), '2026-04-01'));

		// Bimestriel et trimestriel : les 1ers du mois intermédiaires sont sautés.
		$this->assertFalse(AlertLib::isDue($configuration('2026-03-01', \quotation\Configuration::BIMONTHLY), '2026-04-01'));
		$this->assertTrue(AlertLib::isDue($configuration('2026-03-01', \quotation\Configuration::BIMONTHLY), '2026-05-01'));

		$this->assertFalse(AlertLib::isDue($configuration('2026-03-01', \quotation\Configuration::QUARTERLY), '2026-05-01'));
		$this->assertTrue(AlertLib::isDue($configuration('2026-03-01', \quotation\Configuration::QUARTERLY), '2026-06-01'));

		// Le passage d'année ne change rien, et un retard ne se rattrape pas deux fois.
		$this->assertTrue(AlertLib::isDue($configuration('2025-12-01', \quotation\Configuration::BIMONTHLY), '2026-02-01'));
		$this->assertTrue(AlertLib::isDue($configuration('2025-06-01', \quotation\Configuration::MONTHLY), '2026-02-01'), 'un envoi manqué depuis longtemps reste dû');

	}

	/**
	 * ⚠️ Le débordement de fin de mois de PHP, vérifié plutôt que découvert en
	 * production : un dernier jour de mois qui tombe en février ne donne pas le 28
	 * février mais le 1er, 2 ou 3 mars, février n'ayant ni 29 ni 30 ni 31.
	 *
	 * C'est acceptable ici, trois jours de validité au plus sur un prix qui en vaut
	 * VALIDITY_MONTHS mois, mais ça ne l'est pas partout : ce test est le rappel que la
	 * fonction ne borne pas au dernier jour du mois.
	 *
	 * La date exacte est le propos, donc le mois de départ est choisi pour que
	 * l'échéance tombe en février 2027 : le 31 décembre à deux mois, le 31 août à
	 * six, et chaque fois le 3 mars. Cela vaut pour toute durée qui n'est pas un
	 * multiple de douze mois : à douze, le départ serait un 28 février, qui ne
	 * déborde pas.
	 */
	public function testMonthEndOverflowsRatherThanClamps(): void {

		[$year, $month] = $this->subtractMonths(2027, 2);
		$last = $this->getLastDay($year, $month);
		$from = sprintf('%04d-%02d-%02d', $year, $month, $last);

		$this->assertEquals(sprintf('2027-03-%02d', $last - 28), SuggestionLib::getValidUntil($from), $from.' déborde sur mars');

		// Un 31 qui tombe sur un mois de 31 jours tombe juste. Le premier mois de 2027
		// qui s'y prête dépend de la durée (mars à deux mois, janvier à six), et il en
		// existe toujours un : deux mois de 31 jours se suivent en juillet et en août.
		$exact = NULL;

		for($target = 1; $target <= 12 and $exact === NULL; $target++) {

			[$year, $month] = $this->subtractMonths(2027, $target);

			if($this->getLastDay($year, $month) === 31 and $this->getLastDay(2027, $target) === 31) {
				$exact = [sprintf('%04d-%02d-31', $year, $month), sprintf('2027-%02d-31', $target)];
			}

		}

		$this->assertTrue($exact !== NULL, 'un 31 qui arrive sur un mois de 31 jours existe');
		$this->assertEquals($exact[1], SuggestionLib::getValidUntil($exact[0]), $exact[0].' tombe juste');

		// Et le jour est **conservé**, pas ramené à la fin du mois : le 28 février
		// ne donne pas le dernier jour du mois d'arrivée.
		$this->assertEquals($this->addMonths(2026, 2, 28), SuggestionLib::getValidUntil('2026-02-28'), 'le quantième est conservé');

	}

	/**
	 * La date à VALIDITY_MONTHS mois, calculée sur l'année et le mois et non par
	 * `DateTime::modify()`, que le test ne peut pas se permettre de recopier. Valable
	 * pour un quantième qui existe dans tous les mois, donc jusqu'au 28.
	 */
	private function addMonths(int $year, int $month, int $day): string {

		$index = $year * 12 + ($month - 1) + QuotationSetting::VALIDITY_MONTHS;

		return sprintf('%04d-%02d-%02d', intdiv($index, 12), $index % 12 + 1, $day);

	}

	/** L'année et le mois situés VALIDITY_MONTHS mois avant ceux donnés. */
	private function subtractMonths(int $year, int $month): array {

		$index = $year * 12 + ($month - 1) - QuotationSetting::VALIDITY_MONTHS;

		return [intdiv($index, 12), $index % 12 + 1];

	}

	private function getLastDay(int $year, int $month): int {
		return (int)date('t', mktime(0, 0, 0, $month, 1, $year));
	}

	/**
	 * La fenêtre de rétention du détail quotidien : elle regarde le calendrier, pas
	 * le contenu. Une date dedans peut ne porter aucune ligne.
	 */
	public function testRetentionWindowIsCalendarOnly(): void {

		$this->assertTrue(ReferenceLib::isWithinRetention(date('Y-m-d')), 'aujourd\'hui est dans la fenêtre');

		$edge = new \DateTime()->modify('-'.ReferenceLib::DAILY_RETENTION.' day')->format('Y-m-d');
		$before = new \DateTime()->modify('-'.(ReferenceLib::DAILY_RETENTION + 1).' day')->format('Y-m-d');

		$this->assertTrue(ReferenceLib::isWithinRetention($edge), 'la borne appartient à la fenêtre');
		$this->assertFalse(ReferenceLib::isWithinRetention($before), 'un jour de plus et le détail a été purgé');

	}

	/**
	 * L'arrêté courant est décalé de REFERENCE_DELAY jours : le calcul d'un jour a
	 * besoin des ventes de ce jour-là, qui arrivent avec du retard.
	 */
	public function testCurrentDateLagsBehindToday(): void {

		$current = ReferenceLib::getCurrentDate();

		$this->assertTrue($current < date('Y-m-d'), 'l\'arrêté courant n\'est jamais aujourd\'hui');

		$this->assertEquals(
			new \DateTime()->modify('-'.QuotationSetting::REFERENCE_DELAY.' day')->format('Y-m-d'),
			$current
		);

	}

	private function quotation(?float $own, ?float $reference): Quotation {

		return new Quotation([
			'ownPrivate' => $own,
			'resultPrivate' => ($reference === NULL) ? NULL : ['price' => $reference, 'median' => $reference * 2],
		]);

	}

	/**
	 * L'écart du lecteur au prix de référence, en proportion et signé : c'est lui
	 * qui alimente la pastille « ▲ 24 % ».
	 */
	public function testDeviationIsSignedAndRelative(): void {

		$this->assertEquals(0.25, ResultLib::getDeviation($this->quotation(5.0, 4.0), 'Private'), 'un quart au-dessus');
		$this->assertEquals(-0.25, ResultLib::getDeviation($this->quotation(3.0, 4.0), 'Private'), 'un quart en dessous');
		$this->assertEquals(0.0, ResultLib::getDeviation($this->quotation(4.0, 4.0), 'Private'), 'au prix de référence');

	}

	/**
	 * Sans prix déclaré, ou sans référence, il n'y a pas d'écart — et surtout pas un
	 * écart de zéro, qui se lirait « vous êtes au prix du marché ». C'est la même
	 * règle qui vide la colonne « Votre position ».
	 */
	public function testDeviationIsNullRatherThanZeroWhenNothingToCompare(): void {

		$this->assertEquals(NULL, ResultLib::getDeviation($this->quotation(NULL, 4.0), 'Private'), 'pas de prix déclaré');
		$this->assertEquals(NULL, ResultLib::getDeviation($this->quotation(5.0, NULL), 'Private'), 'pas de cotation publiée');
		$this->assertEquals(NULL, ResultLib::getDeviation($this->quotation(5.0, 0.0), 'Private'), 'référence nulle : pas de division');

	}

}
?>
