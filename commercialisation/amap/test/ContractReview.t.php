<?php
namespace amap;

/**
 * La dernière marche relit chaque règle du contrat avant de le publier.
 *
 * Ce qui s'y prouve :
 * 1. chaque règle réglable a son « Changer », les absences seulement sur un panier de saison, dont
 *    l'engagement se dit en absences ;
 * 2. le panneau d'une règle ne porte que ses champs, et son action n'écrit qu'eux ;
 * 3. les règles qui se contredisent se signalent en nommant la règle avec sa valeur, et ce
 *    signalement ne bloque pas la publication ;
 * 4. « Publier le contrat » demande confirmation, sur la marche comme sur la tête de la fiche.
 *
 * Lancement : dev/test package=amap file=ContractReview
 */
class ContractReviewTest extends SubscriptionFixtureTest {

	public function testEachRuleHasItsLineAndItsChange(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract] = $this->draft();

		$html = $this->renderPublish($eContract);

		foreach([ContractLib::RULE_PAYMENT, ContractLib::RULE_ENGAGEMENT, ContractLib::RULE_ABSENCES, ContractLib::RULE_SUBSCRIPTIONS] as $rule) {
			$this->assertTrue(str_contains($html, 'href="'.ContractUi::urlUpdateRule($eContract, $rule).'"'), 'la règle '.$rule.' n\'a pas son « Changer »');
		}

		$this->connect(self::USER);
		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);
		$this->connect($this->userProducer);

		$html = $this->renderPublish($eContract);

		$this->assertFalse(str_contains($html, ContractUi::urlUpdateRule($eContract, ContractLib::RULE_ABSENCES)), 'une commande par date relit des absences qu\'elle n\'a pas');

	}

	public function testARulePanelWritesOnlyItsRule(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eContract] = $this->draft();

		$action = $this->executePageAction('amap/contract:updateRule', ['id' => $eContract['id'], 'rule' => ContractLib::RULE_ABSENCES], 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'le panneau des absences ne s\'ouvre pas');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
		$panel = new ContractUi()->updateRule($data->e, $data->rule, $data->properties);

		$this->assertTrue(str_contains($panel->body, 'name="absence"') and str_contains($panel->body, 'name="absenceDelay"'), 'le panneau des absences ne porte pas ses champs');
		$this->assertFalse(str_contains($panel->body, 'name="places"') or str_contains($panel->body, 'name="absencesMax"'), 'le panneau des absences porte les champs d\'une autre règle');

		[$class] = $this->executePage('amap/contract:updateRule', ['id' => $eContract['id'], 'rule' => 'name'], 'GET');

		$this->assertEquals(\NotExpectedAction::class, $class, 'une règle inconnue ouvre un panneau');

		// Le POST porte aussi des places : seules les propriétés de la règle s'écrivent.
		[$class, $reason] = $this->executePage('amap/contract:doUpdateRule', [
			'id' => $eContract['id'],
			'rule' => ContractLib::RULE_ENGAGEMENT,
			'absencesMax' => '3',
			'absencesMin' => '',
			'places' => '5'
		]);

		$this->assertEquals(\ReloadAction::class, $class, 'l\'engagement ne s\'enregistre pas ('.var_export($reason, TRUE).')');

		$eContractRead = ContractLib::getByProducerAndId($eProducer, $eContract['id']);

		$this->assertEquals(3, $eContractRead['absencesMax'], 'le maximum d\'absences n\'est pas écrit');
		$this->assertEquals(NULL, $eContractRead['places'], 'le panneau de l\'engagement écrit les places');

		[$class] = $this->executePage('amap/contract:doUpdateRule', ['id' => $eContract['id'], 'rule' => 'name', 'name' => 'zzTest renommé']);

		$this->assertEquals(\NotExpectedAction::class, $class, 'une règle inconnue écrit le contrat');

	}

	public function testContradictoryRulesAreSignaledWithoutBlocking(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eContract] = $this->draft();

		$eContractRead = $this->prepared($eProducer, $eContract);
		$distributions = $eContractRead['cDistribution']->count();

		$with = function(array $values) use ($eContractRead): Contract {

			$eContract = clone $eContractRead;

			foreach($values as $property => $value) {
				$eContract[$property] = $value;
			}

			return $eContract;

		};

		$this->assertEquals([], ContractLib::getConflicts($eContractRead), 'les règles de départ se contredisent');

		$this->assertEquals(
			[ContractLib::CONFLICT_ABSENCES],
			ContractLib::getConflicts($with(['absencesMax' => 0, 'absence' => Contract::DEDUCT])),
			'un maximum d\'absences à zéro ne contredit pas la déduction des absences'
		);

		$this->assertEquals(
			[ContractLib::CONFLICT_ABSENCES],
			ContractLib::getConflicts($with(['absencesMax' => 0, 'absence' => Contract::POSTPONE, 'absenceDelay' => 2])),
			'un maximum d\'absences à zéro ne contredit pas un délai de prévenance'
		);

		$this->assertEquals(
			[],
			ContractLib::getConflicts($with(['absencesMax' => 0, 'absence' => Contract::POSTPONE, 'absenceDelay' => 0])),
			'le report sans délai, valeur de départ, se signale sous un maximum d\'absences à zéro'
		);

		$this->assertEquals(
			[],
			ContractLib::getConflicts($with(['absencesMax' => 1, 'absence' => Contract::DEDUCT, 'absenceDelay' => 0])),
			'une absence encore possible se signale comme impossible'
		);

		// Un nombre exact d'absences en laisse autant, le minimum valant au moins 1.
		$this->assertEquals(
			[],
			ContractLib::getConflicts($with(['absencesMin' => 2, 'absencesMax' => 2, 'absence' => Contract::DEDUCT, 'absenceDelay' => 0])),
			'un nombre exact d\'absences se signale comme n\'en laissant aucune'
		);

		$this->assertEquals(
			[],
			ContractLib::getConflicts($with(['absencesMax' => 0, 'profile' => Contract::ORDER_BY_DATE, 'distributionsMin' => $distributions, 'absence' => Contract::DEDUCT])),
			'une commande par date, qui n\'a pas d\'absences, se signale sur un maximum d\'absences'
		);

		$this->assertEquals(
			[ContractLib::CONFLICT_LATE],
			ContractLib::getConflicts($with(['subscriptionLate' => Contract::DENIED, 'subscriptionEndAt' => $eContractRead['startAt']])),
			'une clôture le jour de la première distribution ne contredit pas l\'entrée refusée'
		);

		$this->assertEquals(
			[],
			ContractLib::getConflicts($with(['subscriptionLate' => Contract::PRORATA, 'subscriptionEndAt' => $eContractRead['startAt']])),
			'une clôture tardive contredit une entrée en cours de saison acceptée'
		);

		// La contradiction se signale sur la marche sans la fermer.
		$this->connect(self::USER);
		$this->tune($eContract, ['absencesMax' => 0, 'absence' => Contract::DEDUCT]);
		$this->connect($this->userProducer);

		$this->assertEquals([ContractLib::CONFLICT_ABSENCES], ContractLib::getConflicts($this->prepared($eProducer, $eContract)), 'le contrat enregistré ne se contredit pas');
		$this->assertTrue(str_contains($this->renderPublish($eContract), 'contract:doPublish'), 'la contradiction bloque la publication');

	}

	/**
	 * Les absences d'une saison de paniers se comptent sur les distributions de la période, posées
	 * avec les réglages (`ContractLib::prepareSettings()`). L'aide sous le maximum d'absences dit ce
	 * que les deux bornes laissent retenir au premier rendu, et le script qui la recompte pendant la
	 * saisie lit sur le champ ce que le Lib a lu : la même règle appliquée à ses attributs rend le
	 * même texte que le premier rendu.
	 */
	public function testAbsencesAreCountedOnWhatAMemberKeeps(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eContract] = $this->draft();

		$eContractRead = $this->prepared($eProducer, $eContract);
		$distributions = $eContractRead['cDistribution']->count();

		if($this->assertDecorPresent($distributions >= 4, 'le contrat du décor couvre au moins quatre distributions') === FALSE) {
			return;
		}

		$prepare = function(array $values) use ($eContractRead): Contract {

			$eContract = clone $eContractRead;

			foreach($values as $property => $value) {
				$eContract[$property] = $value;
			}

			ContractLib::prepareSettings($eContract);

			return $eContract;

		};

		$cases = [
			'sans limite' => [['absencesMax' => NULL], $distributions],
			'maximum sous la période' => [['absencesMax' => 3], $distributions],
			'aucune absence' => [['absencesMax' => 0], $distributions],
			'minimum sans maximum' => [['absencesMin' => 2], $distributions],
			'minimum sous le maximum' => [['absencesMin' => 2, 'absencesMax' => 4], $distributions],
			'nombre exact' => [['absencesMin' => 2, 'absencesMax' => 2], $distributions],
			'minimum d\'une commande par date' => [['profile' => Contract::ORDER_BY_DATE, 'distributionsMin' => $distributions - 4, 'absencesMax' => 1], $distributions],
			'sans période' => [['startAt' => NULL, 'endAt' => NULL, 'absencesMax' => 0], 0]
		];

		foreach($cases as $case => [$values, $total]) {
			$this->assertEquals($total, $prepare($values)['distributionsTotal'], $case.' : le jeu des absences est faux');
		}

		// Le script ne lit rien sur une commande par date, ni sur un contrat sans période.
		foreach(['minimum d\'une commande par date', 'sans période'] as $case) {
			[$attributes] = $this->renderMaximum($prepare($cases[$case][0]));
			$this->assertFalse(isset($attributes['data-distributions']), $case.' : le script recompte une aide qui ne compte rien');
		}

		$variants = [
			['absencesMax' => NULL],
			['absencesMax' => 3, 'absence' => Contract::POSTPONE, 'subscriptionLate' => Contract::PRORATA],
			['absencesMax' => 1, 'absence' => Contract::DEDUCT, 'subscriptionLate' => Contract::DENIED],
			['absencesMax' => 0, 'absence' => Contract::DEDUCT],
			['absencesMax' => $distributions],
			['absencesMax' => $distributions + 5],
			['absencesMin' => $distributions],
			['absencesMin' => 3, 'subscriptionLate' => Contract::PRORATA],
			['absencesMin' => 2, 'absencesMax' => 4, 'absence' => Contract::DEDUCT, 'subscriptionLate' => Contract::PRORATA],
			['absencesMin' => 2, 'absencesMax' => 2],
			['absencesMin' => 2, 'absencesMax' => 1],
			['absencesMin' => $distributions - 1, 'absencesMax' => $distributions - 1, 'subscriptionLate' => Contract::PRORATA]
		];

		foreach($variants as $values) {

			$eContractCase = $prepare($values);

			[$attributes, $info] = $this->renderMaximum($eContractCase);

			$case = json_encode($values);

			$this->assertEquals((string)$distributions, $attributes['data-distributions'] ?? NULL, $case.' : le script ne compte pas les distributions de la période');
			$this->assertEquals($eContractCase['absence'], $attributes['data-absence'] ?? NULL, $case.' : le script ne lit pas le régime enregistré');
			$this->assertEquals($eContractCase['subscriptionLate'], $attributes['data-subscription-late'] ?? NULL, $case.' : le script ne lit pas l\'entrée en cours de contrat enregistrée');

			$this->assertEquals(
				$info,
				$this->script($attributes, $eContractCase['absencesMin'], $eContractCase['absencesMax'], $eContractCase['absence'], $eContractCase['subscriptionLate']),
				$case.' : le premier rendu et le script ne disent pas la même chose'
			);

			$this->assertEquals(0, preg_match('/\{[a-z]+\}/', $info), $case.' : l\'aide garde un nombre que rien n\'a remplacé : '.$info);

		}

		// Le panneau de l'engagement, qui ne porte ni le régime ni l'entrée en cours de contrat, passe
		// par la même préparation.
		$action = $this->executePageAction('amap/contract:updateRule', ['id' => $eContract['id'], 'rule' => ContractLib::RULE_ENGAGEMENT], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
		$panel = new ContractUi()->updateRule($data->e, $data->rule, $data->properties);

		$this->assertTrue(str_contains($panel->body, 'data-distributions="'.$distributions.'"'), 'le panneau de l\'engagement ne donne pas au script les distributions de la période');
		$this->assertTrue(str_contains($panel->body, 'id="amap-contract-absences"'), 'le panneau de l\'engagement n\'a pas l\'aide sous le maximum d\'absences');

	}

	/** Les attributs du champ du maximum d'absences, décodés, et le texte de l'aide sous lui. */
	private function renderMaximum(Contract $eContract): array {

		$html = new \util\FormUi()->dynamicField($eContract, 'absencesMax');

		preg_match('/<input[^>]*name="absencesMax"[^>]*>/', $html, $input);
		preg_match_all('/(data-[a-z-]+)="([^"]*)"/', $input[0] ?? '', $matches, PREG_SET_ORDER);

		$attributes = [];

		foreach($matches as [, $name, $value]) {
			$attributes[$name] = html_entity_decode($value, ENT_QUOTES | ENT_HTML5);
		}

		preg_match('/id="amap-contract-absences">(.*?)<\/div>/s', $html, $info);

		return [$attributes, html_entity_decode($info[1] ?? '', ENT_QUOTES | ENT_HTML5)];

	}

	/**
	 * La règle de `AmapContract.refreshAbsences()` (`static/js/contract.js`), appliquée aux attributs
	 * du champ : le dépôt n'a pas de banc pour le script, et ce double tient ses phrases et ses
	 * nombres à ceux du premier rendu.
	 */
	private function script(array $attributes, ?int $minimum, ?int $maximum, string $absence, string $late): string {

		$label = fn(string $name): ?string => $attributes['data-label-'.$name] ?? NULL;
		$total = (int)$attributes['data-distributions'];

		if($absence === ($attributes['data-postpone'] ?? NULL)) {
			$minimum = NULL;
		}

		if($minimum === NULL and $maximum === NULL) {
			return $label('empty');
		}

		if(($minimum !== NULL and $minimum >= $total) or ($maximum !== NULL and $maximum >= $total)) {
			return $label('too-high');
		}

		if($minimum !== NULL and $maximum !== NULL and $minimum > $maximum) {
			return $label('above-maximum');
		}

		if($maximum === 0) {
			$text = $label('none');
		} else {

			$keptMin = ($maximum === NULL) ? NULL : $total - $maximum;
			$keptMax = ($minimum === NULL) ? NULL : $total - $minimum;

			if($keptMax === NULL) {
				$kept = str_replace('{value}', $keptMin, $label('kept-at-least'));
			} else if($keptMin === NULL) {
				$kept = str_replace('{value}', $keptMax, $label('kept-at-most'));
			} else if($keptMin === $keptMax) {
				$kept = str_replace('{value}', $keptMin, $label('kept-exactly'));
			} else {
				$kept = str_replace(['{minimum}', '{maximum}'], [$keptMin, $keptMax], $label('kept-between'));
			}

			$text = str_replace(['{kept}', '{maximum}'], [$kept, (string)$maximum], $label($absence));

		}

		if($label('late-'.$late) !== NULL and $minimum !== NULL) {
			$text .= ' '.$label('late-'.$late);
		}

		return $text;

	}

	public function testPublishingAsksForConfirmation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eContract] = $this->draft();

		$this->assertTrue($this->asksConfirmation($this->renderPublish($eContract), $eContract), 'la marche publie sans confirmation');

		$eContractRead = $this->prepared($eProducer, $eContract);
		$eContractRead['cContractProduct'] = ContractProductLib::getByContract($eContractRead);
		SubscriptionLib::fillProductStructure($eContractRead, $eContractRead['cContractProduct']);
		ContractProductLib::applyPrices($eContractRead['cContractProduct']);
		$eContractRead['cSubscription'] = new \Collection();
		$eContractRead['placesLeft'] = NULL;
		$eContractRead['pointsServed'] = 0;
		$eContractRead['hasRenewSources'] = FALSE;
		$eContractRead['eCampaign'] = new \selling\Campaign();
		$eContractRead['invoicePeriods'] = [];
		$eContractRead['invoiceMixed'] = 0;

		$this->assertTrue($this->asksConfirmation(new ContractUi()->getHeader($eProducer['producer'], $eProducer, $eContractRead, Contract::PRODUCER), $eContract), 'la tête de la fiche publie sans confirmation');

	}

	/** Le geste qui publie ce contrat porte une confirmation, quel qu'en soit le texte. */
	private function asksConfirmation(string $html, Contract $eContract): bool {
		return preg_match('/<a data-ajax="\/amap\/contract:doPublish" post-id="'.$eContract['id'].'"[^>]* data-confirm="[^"]+"/', $html) === 1;
	}

	/**
	 * Le contrat de `scene()` rendu au brouillon : huit distributions tenues et une formule, au nom
	 * du producteur.
	 */
	private function draft(): array {

		$this->connect(self::USER);

		[, $eContract] = $this->scene();

		$this->connect(self::USER);
		$this->tune($eContract, ['status' => Contract::DRAFT]);
		$this->connect($this->userProducer);

		$eProducer = $this->producer($eContract);
		$eProducer['amap'] = $this->getStructure($this->amap);

		return [$eProducer, $eContract];

	}

	/** Le contrat relu avec ses réglages, comme la route `publier` le prépare pour `getConflicts()`. */
	private function prepared(Producer $eProducer, Contract $eContract): Contract {

		$eContractRead = ContractLib::getByProducerAndId($eProducer, $eContract['id']);

		ContractLib::prepareSettings($eContractRead);

		return $eContractRead;

	}

	private function renderPublish(Contract $eContract): string {

		return $this->renderView(
			'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/publier',
			'amap/contract',
			'/ferme/{id}/amap/{amap}/contrats/{contract@int}/publier'
		);

	}

}
?>
