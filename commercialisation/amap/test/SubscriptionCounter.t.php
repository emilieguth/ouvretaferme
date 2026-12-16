<?php
namespace amap;

/**
 * Le compteur de « Mes distributions », sous la grille des dates : ce que la page décide qu'il montre
 * (`SubscriptionLib::getDatesCounter()`), et ce que `subscription.js` lit dans son rendu pour refaire
 * ces décisions au geste.
 *
 * Ce qui s'y prouve :
 * 1. la page pose sur la souscription ce que le compteur montre au premier rendu : les dates retenues
 *    sur celles que la grille propose, les absences posées et permises, la phrase due ;
 * 2. l'adhérent lit qu'il posera ses absences plus tard, et celui qui inscrit ne le lit pas ;
 * 3. un contrat sans absence permise n'a ni chiffre d'absences ni phrase, et son refus va au chiffre
 *    des distributions ;
 * 4. un producteur qui ne laisse pas l'adhérent poser ses absences (`Producer::absenceBy`), ou une
 *    dernière date déjà passée son délai de prévenance, n'a pas la phrase ;
 * 5. un nombre de dates que l'envoi refuserait désigne le chiffre des absences, et cache la phrase ;
 * 6. plus aucune absence à poser cache la phrase ;
 * 7. le rendu porte ce que `subscription.js` lit : les ids des chiffres et `data-allowed`.
 *
 * Lancement : dev/test package=amap file=SubscriptionCounter
 */
class SubscriptionCounterTest extends SubscriptionFixtureTest {

	const WEEKS = 8;
	const PRICE = 12.5;

	public function testThePagePosesTheCounter(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract] = $this->scene(self::WEEKS, self::PRICE);

		$this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));
		$this->tune($eContract, ['absencesMax' => 2]);

		$this->connect($this->userEmployee);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/contrats/'.$eContract['id'].'/souscrire');

		$this->assertEquals([
			'kept' => self::WEEKS,
			'total' => self::WEEKS,
			'absent' => 0,
			'allowed' => 2,
			'absences' => TRUE,
			'under' => 0,
			'over' => NULL,
			'refused' => NULL,
			'later' => TRUE,
			'laterShown' => TRUE
		], $data->eSubscription['datesCounter'], 'la page ne pose pas ce que le compteur montre au premier rendu');

	}

	public function testTheCounterDecides(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene(self::WEEKS, self::PRICE);

		$counter = fn(int $kept, ?int $minimum, int $minimumKept, ?int $maximum, bool $forOther = FALSE, bool $absenceOpen = TRUE) => SubscriptionLib::getDatesCounter($eContract, $kept, self::WEEKS, $minimum, $minimumKept, $maximum, $forOther, $absenceOpen);
		$pick = fn(array $values, array $keys) => array_intersect_key($values, array_flip($keys));

		// Au plus 2 absences sur 8 : un plancher de 6 dates.
		$this->tune($eContract, ['absencesMax' => 2]);

		$this->assertEquals(['absent' => 1, 'allowed' => 2, 'refused' => NULL, 'later' => TRUE, 'laterShown' => TRUE], $pick($counter(7, 6, 6, NULL), ['absent', 'allowed', 'refused', 'later', 'laterShown']), 'une absence posée sur deux permises ne laisse pas la phrase');
		$this->assertEquals(['refused' => NULL, 'laterShown' => FALSE], $pick($counter(6, 6, 6, NULL), ['refused', 'laterShown']), 'plus aucune absence à poser montre la phrase');
		$this->assertEquals(['under' => 1, 'refused' => 'absent', 'laterShown' => FALSE], $pick($counter(5, 6, 6, NULL), ['under', 'refused', 'laterShown']), 'une absence de trop ne désigne pas le chiffre des absences');

		$this->assertEquals(['later' => FALSE, 'laterShown' => FALSE], $pick($counter(8, 6, 6, NULL, forOther: TRUE), ['later', 'laterShown']), 'celui qui inscrit lit une phrase qui s\'adresse à l\'adhérent');
		$this->assertFalse($counter(8, 6, 6, NULL, absenceOpen: FALSE)['later'], 'la phrase promet une absence que le délai de prévenance ferme déjà');

		$eContract['producer']['absenceBy'] = new \Set(Producer::REFERENT);
		$this->assertFalse($counter(8, 6, 6, NULL)['later'], 'la phrase promet un geste que le producteur ne laisse pas à l\'adhérent');
		$eContract['producer']['absenceBy'] = new \Set(Producer::CUSTOMER);

		// Entre 2 et 4 absences : 7 dates retenues en laissent une qui manque.
		$this->tune($eContract, ['absencesMin' => 2, 'absencesMax' => 4]);

		$this->assertEquals(['over' => 1, 'refused' => 'absent', 'later' => TRUE, 'laterShown' => FALSE], $pick($counter(7, 4, 4, 6), ['over', 'refused', 'later', 'laterShown']), 'une absence qui manque laisse la phrase, ou ne désigne pas le chiffre des absences');
		$this->assertEquals(['over' => 0, 'refused' => NULL, 'laterShown' => TRUE], $pick($counter(6, 4, 4, 6), ['over', 'refused', 'laterShown']), 'le minimum d\'absences atteint garde un refus');

		// Au moins 2 absences, sans maximum : il en reste toujours à poser.
		$this->tune($eContract, ['absencesMin' => 2, 'absencesMax' => NULL]);

		$this->assertEquals(['allowed' => NULL, 'absences' => TRUE, 'laterShown' => TRUE], $pick($counter(2, NULL, 1, 6), ['allowed', 'absences', 'laterShown']), 'sans maximum d\'absences, la phrase se cache');

		// Aucune absence : le plancher retient toutes les dates.
		$this->tune($eContract, ['absencesMin' => NULL, 'absencesMax' => 0]);

		$this->assertEquals(['allowed' => 0, 'absences' => FALSE, 'later' => FALSE], $pick($counter(8, 8, 8, NULL), ['allowed', 'absences', 'later']), 'un contrat sans absence permise compte des absences ou les promet');
		$this->assertEquals('kept', $counter(7, 8, 8, NULL)['refused'], 'sans chiffre d\'absences, le refus ne va pas au chiffre des distributions');

	}

	public function testTheRenderCarriesWhatTheScriptReads(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract] = $this->scene(self::WEEKS, self::PRICE);

		$this->tune($eContract, ['absencesMax' => 2]);

		$mine = $this->subscribeFormAsPage($eStructureAmap, $eContract, FALSE);

		foreach(['subscription-counter', 'subscription-counter-kept', 'subscription-counter-absent-value', 'subscription-counter-refused', 'subscription-counter-refusal', 'subscription-counter-amount', 'subscription-counter-later'] as $id) {
			$this->assertTrue(str_contains($mine, 'id="'.$id.'"'), 'le rendu de l\'adhérent n\'a pas l\'id '.$id.' que subscription.js lit');
		}

		$this->assertTrue(str_contains($mine, 'id="subscription-counter-later" data-allowed="2"'), 'la phrase ne porte pas les absences permises que subscription.js compare');

		// La phrase est l'annotation de la carte (`DesignUi::getFiguresLine()`) : cachée par hide,
		// elle laisse la carte en grille et les chiffres à leurs largeurs (component.css).
		$dom = new \DOMDocument();
		@$dom->loadHTML('<?xml encoding="utf-8"?>'.$mine);
		$later = $dom->getElementById('subscription-counter-later');

		$this->assertEquals('subscription-counter', $later?->parentNode->getAttribute('id'), 'la phrase n\'est pas dans la carte des chiffres, dont la grille la range');
		$this->assertTrue(in_array('util-annotation', explode(' ', $later?->getAttribute('class') ?? '')), 'la phrase n\'est pas l\'annotation de la carte');

		$this->assertFalse(str_contains($mine, 'util-block-sticked'), 'une grille de deux mois colle son compteur');

		$his = $this->subscribeFormAsPage($eStructureAmap, $eContract, TRUE);

		$this->assertFalse(str_contains($his, 'id="subscription-counter-amount"'), 'celui qui inscrit lit un montant que sa marche « La signature » porte déjà');
		$this->assertFalse(str_contains($his, 'id="subscription-counter-later"'), 'celui qui inscrit lit une phrase qui s\'adresse à l\'adhérent');

	}

}
