<?php
namespace main;

/**
 * La carte « Personnalisez l'apparence » d'un site ou d'une boutique ne paraît que dans les 30 jours qui suivent la
 * création, quand l'offre qui ouvre la personnalisation finit dans moins d'un mois, et quand elle a fini (décidé le
 * 2026-11-18). Elle ne dit la fin que d'une apparence enregistrée autre que celle de base. La fin arrive déjà lue
 * (\structure\StructureLib::getFeatureEnd(), éprouvée par subscription/SubscriptionFeatureEnd) : la règle se joue sans base.
 *
 * Lancement : dev/test package=main file=CustomizeCard
 */
class CustomizeCardTest extends \Test {

	const NOW = '2027-06-01 10:00:00';
	const OLD = '2026-01-01 10:00:00';

	public function testNewDuringThirtyDays(): void {

		$this->setClock(self::NOW);

		$this->assertEquals(['state' => CustomizeLib::NEW], CustomizeLib::getCard('2027-05-03 10:00:00', [], FALSE), 'créé il y a 29 jours, la carte invite');
		$this->assertEquals(['state' => CustomizeLib::NEW], CustomizeLib::getCard('2027-05-02 10:00:00', [], TRUE), 'créé il y a 30 jours jour pour jour, la carte invite encore');
		$this->assertEquals(NULL, CustomizeLib::getCard('2027-05-02 09:59:59', [], FALSE), 'passé 30 jours, sans fin d\'offre, la carte ne paraît plus');
		$this->assertEquals(NULL, CustomizeLib::getCard(self::OLD, ['endDate' => '2027-12-31', 'ended' => FALSE], TRUE), 'une offre qui court plus d\'un mois ne fait pas paraître la carte');

	}

	public function testEndingWithinOneMonth(): void {

		$this->setClock(self::NOW);

		$this->assertEquals(
			['state' => CustomizeLib::ENDING, 'date' => '2027-06-30'],
			CustomizeLib::getCard(self::OLD, ['endDate' => '2027-06-29', 'ended' => FALSE], TRUE),
			'l\'offre finit dans moins d\'un mois : la carte dit le lendemain de la fin'
		);

		$this->assertEquals(NULL, CustomizeLib::getCard(self::OLD, ['endDate' => '2027-07-01', 'ended' => FALSE], TRUE), 'une fin à un mois jour pour jour n\'est pas encore annoncée');

		$this->assertEquals(
			['state' => CustomizeLib::NEW],
			CustomizeLib::getCard(self::OLD, ['endDate' => '2027-06-29', 'ended' => FALSE], FALSE),
			'une apparence de base ne change pas à la fin : la carte invite sans annoncer de fin'
		);

	}

	public function testEnded(): void {

		$this->setClock(self::NOW);

		$this->assertEquals(['state' => CustomizeLib::ENDED], CustomizeLib::getCard(self::OLD, ['endDate' => '2027-05-31', 'ended' => TRUE], TRUE), 'l\'offre a fini : la carte dit l\'apparence de base revenue');
		$this->assertEquals(['state' => CustomizeLib::ENDED], CustomizeLib::getCard('2027-05-20 10:00:00', ['endDate' => '2027-05-31', 'ended' => TRUE], TRUE), 'la fin passe avant les 30 jours');
		$this->assertEquals(['state' => CustomizeLib::NEW], CustomizeLib::getCard(self::OLD, ['endDate' => '2027-05-31', 'ended' => TRUE], FALSE), 'une apparence de base n\'a rien repris : la carte invite');

	}

}
?>
