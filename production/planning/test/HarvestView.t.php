<?php
namespace planning;

/**
 * La saisie de l'écran Récoltes : rapide sur l'écran par série, où chaque case vide d'un jour qu'on peut saisir
 * porte son champ, et par espèce ou par série selon une préférence du membre (`viewPlanningHarvestEntry`), qui se
 * retient sur lui et vaut pour toutes les semaines. Une semaine passée ouvre son jour proposé.
 *
 * Le décor est monté dans la transaction de la méthode, sur la structure du décor `series`.
 *
 * Lancement : dev/test package=planning file=HarvestView
 */
class HarvestViewTest extends HarvestFixtureTest {

	/**
	 * Par série, chaque case vide du jour porte le « + » du pavé, qui déplie sa saisie détaillée, et la ligne ne
	 * s'ouvre pas au toucher. La semaine précédente reste, et la liste dit sa forme aux réponses qui la visent
	 * (`data-quick`, `data-entry`).
	 */
	public function testQuick(): void {

		$eCultivation = $this->createCultivationExpected([\Clock::week()]);

		[$document, $data] = $this->render();

		$row = $document->querySelector('#planning-harvest-'.$eCultivation['id']);

		if($this->assertTrue($row !== NULL, 'la culture n\'a pas de ligne') === FALSE) {
			return;
		}

		$list = $document->querySelector('#planning-harvest-list');

		$this->assertTrue($data->quick, 'l\'écran par série n\'est pas en saisie rapide');
		$this->assertEquals('1', $list?->getAttribute('data-quick'), 'la liste ne dit pas sa forme à ses requêtes');
		$this->assertEquals(\structure\Member::SERIES, $list?->getAttribute('data-entry'), 'la liste ne dit pas sa saisie à ses requêtes');
		$this->assertTrue($row->querySelectorAll('[data-keypad-url][post-date="'.\Clock::date().'"]')->length > 0, 'la case du jour n\'ouvre pas le pavé');

		// La saisie détaillée du pavé se déplie par la route d'ajout de la même case (variété, calibre, temps)
		$opener = $row->querySelector('[data-keypad-url][post-date="'.\Clock::date().'"]');
		parse_str((string)parse_url((string)$opener?->getAttribute('data-keypad-detail'), PHP_URL_QUERY), $detail);
		$this->assertEquals('/planning/harvestWeek:open', parse_url((string)$opener?->getAttribute('data-keypad-detail'), PHP_URL_PATH), 'la saisie détaillée du pavé ne passe pas par la route d\'ajout');
		$this->assertEquals(['add', (string)$eCultivation['id'], \Clock::date()], [$detail['mode'] ?? NULL, $detail['cultivation'] ?? NULL, $detail['date'] ?? NULL], 'la saisie détaillée du pavé n\'est pas celle de sa case');
		// Seul le « + » ouvre le pavé, au clic comme à Entrée : Tab l'atteint, pas la ligne (décidé le 2026-12-08)
		$this->assertEquals('0', $opener?->getAttribute('tabindex'), 'Tab n\'atteint pas le « + » du jour ouvert');
		$this->assertEquals('-1', $row->getAttribute('tabindex'), 'la ligne entre dans l\'ordre de tabulation');
		$this->assertEquals(1, $document->querySelectorAll('#planning-harvest-'.$eCultivation['id'].' > .planning-harvest-previous')->length, 'la ligne perd la semaine précédente');

	}

	/**
	 * Le choix de la saisie écrit la préférence du membre connecté, que l'écran rechargé relit. Un membre n'écrit
	 * pas celle d'un autre.
	 */
	public function testEntryKept(): void {

		$this->createCultivationExpected([\Clock::week()]);

		[$document, $data] = $this->render();

		$radio = $document->querySelector('#planning-board .util-gestures-bar > .util-segments input[name="viewPlanningHarvestEntry"][value="'.\structure\Member::PLANT.'"]');

		if($this->assertTrue($radio !== NULL, 'l\'écran ne porte pas le choix de la saisie en contrôle segmenté de la ligne de gestes') === FALSE) {
			return;
		}

		$this->assertTrue($radio->hasAttribute('checked') === FALSE, 'la saisie par espèce est cochée pour un membre qui saisit par série');
		$this->assertTrue($document->querySelector('input[name="viewPlanningHarvestEntry"][value="'.\structure\Member::SERIES.'"][checked]') !== NULL, 'la saisie par série n\'est pas cochée');
		$this->assertEquals((string)\structure\StructureLib::getById($this->eStructure['id'])->getMember()['id'], $radio->getAttribute('data-member'), 'le choix ne porte pas le membre que planning.js poste');
		$this->assertEquals(\structure\Member::SERIES, $data->entry, 'la saisie du membre de la fixture, par série, n\'est pas lue');
		$this->assertEquals(\structure\Member::PLANT, \structure\Member::model()->getDefaultValue('viewPlanningHarvestEntry'), 'un nouveau membre ne saisit pas par espèce (décidé le 2026-12-08)');

		$eMember = \structure\StructureLib::getById($this->eStructure['id'])->getMember();

		$action = $this->executePage('structure/member:doUpdatePlanningHarvestEntry', ['id' => $eMember['id'], 'viewPlanningHarvestEntry' => \structure\Member::PLANT], 'POST');
		$this->assertTrue($action instanceof \ReloadAction, 'le membre n\'écrit pas sa préférence : '.implode(', ', $this->getFails($action)));
		$this->assertEquals(\structure\Member::PLANT, $this->getEntryStored($eMember), 'la saisie par espèce ne s\'écrit pas sur le membre');

		\structure\MemberLib::clearCache();

		$action = $this->executePage('ferme/'.$this->eStructure['id'].'/planning/recoltes/'.\Clock::week(), [], 'GET');
		[$data] = $this->runView('harvestWeek', $action);

		$this->assertEquals(\structure\Member::PLANT, $data->entry, 'l\'écran rechargé ne relit pas la préférence');

		$eMemberOther = \structure\MemberLib::getByStructure($this->eStructure, index: NULL)->find(fn($eMemberStructure) => $eMemberStructure['user']->is($this->getMember()) === FALSE)->first();

		if($this->assertDecorPresent($eMemberOther !== NULL, 'la structure '.static::STRUCTURE.' a un second membre') === FALSE) {
			return;
		}

		$entryOther = $this->getEntryStored($eMemberOther);

		$action = $this->executePage('structure/member:doUpdatePlanningHarvestEntry', ['id' => $eMemberOther['id'], 'viewPlanningHarvestEntry' => ($entryOther === \structure\Member::PLANT) ? \structure\Member::SERIES : \structure\Member::PLANT], 'POST');

		$this->assertTrue(($action instanceof \ReloadAction) === FALSE, 'un membre écrit la préférence d\'un autre');
		$this->assertEquals($entryOther, $this->getEntryStored($eMemberOther), 'la préférence d\'un autre membre a changé en base');

	}

	/**
	 * Une semaine à venir ne se saisit pas : la saisie rapide n'y pose aucun champ, et le choix de la saisie y
	 * reste.
	 */
	public function testWeekToCome(): void {

		$weekNext = $this->getSeason().'-W40';

		$this->createCultivationExpected([\Clock::week(), $weekNext]);

		[$document, $data] = $this->render(TRUE, $weekNext);

		$this->assertTrue($data->quick, 'une semaine à venir ne lit pas la préférence du membre');
		$this->assertEquals(0, $document->querySelectorAll('#planning-harvest-list .entry-cell')->length, 'une semaine à venir porte un champ de saisie');
		$this->assertEquals(2, $document->querySelectorAll('input[name="viewPlanningHarvestEntry"]')->length, 'une semaine à venir perd le choix de la saisie');

	}

	/**
	 * Une semaine passée ouvre le jour proposé, où le champ de la saisie rapide attend.
	 */
	public function testPastWeek(): void {

		$weekPrevious = toWeek(week_date_day(\Clock::week(), 1).' - 7 days');

		$this->createCultivationExpected([$weekPrevious]);

		$open = fn(array $days): ?string => array_find_key($days, fn($day) => $day['open']);

		[, $data] = $this->render(TRUE, $weekPrevious);
		$this->assertTrue($open($data->days) !== NULL, 'une semaine passée n\'ouvre aucun jour');
		$this->assertEquals(array_find_key($data->days, fn($day) => $day['proposed']), $open($data->days), 'une semaine passée n\'ouvre pas le jour proposé');

	}

	/**
	 * Une culture de la série du décor prévue sur `$weeks`.
	 */
	private function createCultivationExpected(array $weeks): \series\Cultivation {

		$eCultivation = $this->createCultivation();

		$eCultivation['harvestPeriodExpected'] = \series\Cultivation::WEEK;
		$eCultivation->build(['harvestWeeksExpected'], ['harvestWeeksExpected' => $weeks]);

		\series\CultivationLib::update($eCultivation, ['harvestPeriodExpected', 'harvestWeeksExpected']);

		return $eCultivation;

	}

	/**
	 * La saisie telle que la base la porte pour `$eMember`.
	 */
	private function getEntryStored(\structure\Member $eMember): string {

		return \structure\Member::model()
			->select('viewPlanningHarvestEntry')
			->whereId($eMember['id'])
			->getValue('viewPlanningHarvestEntry');

	}

}
?>
