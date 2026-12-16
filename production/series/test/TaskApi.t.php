<?php
namespace series;

/**
 * Test bout-en-bout de la ressource series\Task (production/series/api/Task_0_1beta.a.php), restée
 * sans filet jusqu'ici alors qu'elle accepte création, modification et suppression.
 *
 * La saisie d'une récolte y tient la place principale : c'est le seul chemin par lequel l'API écrit
 * une quantité récoltée, et il touche trois tables à la fois, le total de l'intervention, le
 * journal daté (series\Harvest) et les cumuls de la mise en culture.
 *
 * L'intervention de récolte est celle du décor (`SeriesFixtureTest`), terminée, avec une quantité
 * déjà saisie par le chemin de l'écran : les cas lisaient la récolte la plus récente de la
 * structure, dont le total et le journal changeaient avec chaque saisie et chaque rechargement.
 *
 * Lancement : dev/test package=series file=TaskApi
 */
class TaskApiTest extends SeriesFixtureTest {

	/** La quantité déjà récoltée sur l'intervention du décor, avant tout geste du cas. */
	const HARVEST_EXISTING = 10.0;

	/** Ce que tout cas exige de la structure : une équipe, et les deux actions des interventions du décor. */
	private function requireDecor(): bool {

		return ($this->requireMember() and $this->requireAction(ACTION_RECOLTE) and $this->requireAction(ACTION_PLANTATION));

	}

	/**
	 * L'intervention de récolte du décor, avec sa quantité, relue entière : c'est le total et
	 * l'unité tels que la base les porte que les cas comparent à la réponse de l'API.
	 */
	private function getTaskHarvestFilled(): Task {

		return $this->once('taskHarvestFilled', function() {

			$eTask = $this->getTaskHarvest();

			$this->createHarvest($eTask, self::HARVEST_EXISTING, toDate(strtotime('NOW - 7 DAY')));

			return Task::model()
				->select(Task::getSelection())
				->whereId($eTask)
				->get();

		});

	}

	public function testList(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eTask = $this->getTask();

		$response = $this->callApi('GET', 'taskList', get: ['start' => 1, 'limit' => 20, 'ids' => [$eTask['id']]]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue(array_key_exists('list', $response['body']));
		$this->assertEquals([$eTask['id']], array_column($response['body']['list'], 'id'), 'l\'intervention du décor est dans la liste');

	}

	/** Une semaine envoyée vide vaut une semaine absente : `plannedWeek=` ne rend pas une liste vide. */
	public function testListEmptyWeekIsAbsent(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eTask = $this->getTask();

		foreach(['plannedWeek', 'doneWeek'] as $name) {

			$response = $this->callApi('GET', 'taskList', get: [$name => '', 'ids' => [$eTask['id']]]);

			$this->assertEquals(200, $response['status'], $name.', statut');
			$this->assertEquals([$eTask['id']], array_column($response['body']['list'] ?? [], 'id'), $name.' vide ne filtre pas');

		}

	}

	/**
	 * Une semaine qui a la forme d'une semaine sans exister est refusée sous son nom, plutôt que de rendre une liste
	 * vide : 2027 n'a que 52 semaines (signalé par un intégrateur le 05/12). 2026-W53 existe et filtre.
	 */
	public function testListWeekThatDoesNotExist(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		foreach(['plannedWeek', 'doneWeek'] as $name) {

			$response = $this->callApi('GET', 'taskList', get: [$name => '2027-W53']);

			$this->assertEquals(400, $response['status'], $name.', statut');
			$this->assertEquals('Task::'.$name.'.check', $response['body'][0]['code'] ?? NULL, $name.', code');

			$response = $this->callApi('GET', 'taskList', get: [$name => '2026-W53']);

			$this->assertEquals(200, $response['status'], $name.', une semaine 53 qui existe');

		}

	}

	/**
	 * Le filtre updatedAtFrom rend les interventions modifiées à partir de l'instant, borne comprise, et celles
	 * jamais modifiées dont la création tombe à partir de lui ; jamais celles d'une autre structure. Les dates
	 * sont posées après 2098 : aucune intervention réelle de la structure n'y atteint, et le cas lit la liste
	 * entière sans la borner à ses identifiants.
	 */
	public function testListUpdatedAtFrom(): void {

		if($this->requireDecor() === FALSE or $this->requireStructureForeign() === FALSE) {
			return;
		}

		$from = '2099-01-01 00:00:00';

		$dates = [
			'modifiée à la borne' => ['2020-01-01 00:00:00', $from],
			'jamais modifiée, créée après' => ['2099-01-02 08:00:00', NULL],
			'modifiée juste avant' => ['2020-01-01 00:00:00', '2098-12-31 23:59:59'],
			'jamais modifiée, créée juste avant' => ['2098-12-31 23:59:59', NULL]
		];

		$ids = [];

		foreach($dates as $label => [$createdAt, $updatedAt]) {

			$eTask = $this->createTask();

			// Les deux dates que le produit pose par NOW() se fixent ici, sans build() : le cas éprouve
			// précisément des dates qu'aucune écriture d'aujourd'hui ne peut poser.
			Task::model()->update($eTask, ['createdAt' => $createdAt, 'updatedAt' => $updatedAt]);

			$ids[$label] = $eTask['id'];

		}

		// Le témoin de l'autre structure n'a pas de Lib qui le modifie (createTaskForeign()) : sa date se pose de même.
		$eTaskForeign = $this->createTaskForeign();
		Task::model()->update($eTaskForeign, ['updatedAt' => '2099-06-01 00:00:00']);

		$response = $this->callApi('GET', 'taskList', get: ['updatedAtFrom' => $from, 'limit' => 500]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(2, $response['body']['count'] ?? NULL, 'deux interventions de la structure tombent à partir de la borne');

		$listed = array_column($response['body']['list'], 'updatedAt', 'id');

		$this->assertEquals($from, $listed[$ids['modifiée à la borne']] ?? NULL, 'la borne est comprise, et updatedAt rend la modification');
		$this->assertEquals('2099-01-02 08:00:00', $listed[$ids['jamais modifiée, créée après']] ?? NULL, 'une intervention jamais modifiée rend sa création dans updatedAt');
		$this->assertFalse(array_key_exists($ids['modifiée juste avant'], $listed), 'une modification avant la borne est écartée');
		$this->assertFalse(array_key_exists($ids['jamais modifiée, créée juste avant'], $listed), 'une création avant la borne est écartée');
		$this->assertFalse(array_key_exists($eTaskForeign['id'], $listed), 'l\'intervention d\'une autre structure est écartée');

	}

	/** Une borne qui n'est pas une date et heure est refusée, sans rendre de liste. */
	public function testListUpdatedAtFromRefusesMalformed(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		foreach(['hier', '2099-01-01', '2099-13-01 00:00:00'] as $value) {

			$response = $this->callApi('GET', 'taskList', get: ['updatedAtFrom' => $value]);

			$this->assertEquals(400, $response['status'], $value.', statut');
			$this->assertEquals('updatedAtFrom.check', $response['body'][0]['code'] ?? NULL, $value.', code');
			$this->assertTrue(is_string($response['body'][0]['message'] ?? NULL) and $response['body'][0]['message'] !== '', $value.', le message est rendu');

		}

	}

	public function testRead(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eTask = $this->getTaskHarvestFilled();

		$response = $this->callApi('GET', 'task/{id}', get: ['id' => $eTask['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($eTask['id'], $response['body']['id'] ?? NULL);
		$this->assertEquals(self::HARVEST_EXISTING, $response['body']['harvest'] ?? NULL);
		$this->assertEquals($eTask['harvestUnit'], $response['body']['harvestUnit'] ?? NULL);
		$this->assertFalse(array_key_exists('createdBy', $response['body']));

	}

	/** Une intervention d'une autre structure ne se lit pas. */
	public function testReadIsScopedToStructure(): void {

		if($this->requireDecor() === FALSE or $this->requireStructureForeign() === FALSE) {
			return;
		}

		$eTaskForeign = $this->createTaskForeign();

		$response = $this->callApi('GET', 'task/{id}', get: ['id' => $eTaskForeign['id']]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * La quantité s'ajoute au total de l'intervention, une ligne datée entre au journal, et les cumuls
	 * de la mise en culture suivent.
	 */
	public function testHarvest(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eTask = $this->getTaskHarvestFilled();

		$this->assertEquals(1, Harvest::model()->whereTask($eTask)->count(), 'le décor a mis une ligne au journal');

		$response = $this->callApi('PATCH', 'task/{id}/harvest', body: [
			'quantity' => 4.0,
			'date' => \Clock::date()
		], get: ['id' => $eTask['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(round(self::HARVEST_EXISTING + 4.0, 1), $response['body']['harvest'] ?? NULL, 'la quantité s\'ajoute au total');
		$this->assertEquals($eTask['harvestUnit'], $response['body']['harvestUnit'] ?? NULL);

		$this->assertEquals(2, Harvest::model()->whereTask($eTask)->count(), 'une ligne est entrée au journal');

		$eHarvest = Harvest::model()
			->select(['quantity', 'date', 'week', 'cultivation'])
			->whereTask($eTask)
			->whereDate(\Clock::date())
			->get();

		$this->assertEquals(4.0, $eHarvest['quantity']);
		$this->assertEquals(\Clock::date(), $eHarvest['date']);
		$this->assertEquals(toWeek(\Clock::date()), $eHarvest['week']);
		$this->assertEquals($eTask['cultivation']['id'], $eHarvest['cultivation']['id'], 'la ligne porte la mise en culture de l\'intervention');

		$cumulated = Cultivation::model()->whereId($eTask['cultivation'])->getValue('harvested');

		$this->assertEquals(round(self::HARVEST_EXISTING + 4.0, 1), round($cumulated, 1), 'le cumul de la mise en culture suit, la récolte étant dans son unité');

	}

	/** Une récolte saisie par clé est signée du compte d'API, la même par une application tierce de la personne qui l'a autorisée. */
	public function testHarvestAuthor(): void {

		if($this->requireDecor() === FALSE or $this->requireUserApi() === FALSE) {
			return;
		}

		$eTask = $this->getTaskHarvestFilled();
		$date = toDate(\Clock::timestamp() - 86400);

		foreach([
			[$this->getUserApi(), fn() => $this->callApi('PATCH', 'task/{id}/harvest', body: ['quantity' => 1.0, 'date' => \Clock::date()], get: ['id' => $eTask['id']]), \Clock::date(), 'clé'],
			[$this->getAdmin(), fn() => $this->callAsThirdParty('PATCH', 'task/{id}/harvest', body: ['quantity' => 1.0, 'date' => $date], get: ['id' => $eTask['id']]), $date, 'jeton tiers'],
		] as [$eUser, $call, $day, $token]) {

			$response = $call();

			$this->assertEquals(200, $response['status'], $token.' : '.json_encode($response['body']));

			$eHarvest = Harvest::model()
				->select(['createdBy'])
				->whereTask($eTask)
				->whereDate($day)
				->sort(['id' => SORT_DESC])
				->get();

			$this->assertTrue($eHarvest['createdBy']->is($eUser), $token.' : la récolte est signée du compte #'.$eUser['id']);

		}

	}

	/**
	 * Une quantité négative corrige une saisie de trop. Le journal en garde la trace comme d'un
	 * mouvement à part entière : il enregistre ce qui s'est passé, pas l'état du jour. Une correction
	 * qui effacerait la ligne de trop ferait disparaître les deux gestes au lieu d'en montrer deux.
	 */
	public function testHarvestAcceptsCorrection(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eTask = $this->getTaskHarvestFilled();

		$journalBefore = Harvest::model()->whereTask($eTask)->count();

		$this->callApi('PATCH', 'task/{id}/harvest', body: [
			'quantity' => 6.0,
			'date' => \Clock::date()
		], get: ['id' => $eTask['id']]);

		$response = $this->callApi('PATCH', 'task/{id}/harvest', body: [
			'quantity' => -2.0,
			'date' => \Clock::date()
		], get: ['id' => $eTask['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(round(self::HARVEST_EXISTING + 4.0, 1), $response['body']['harvest'] ?? NULL, 'le total de l\'intervention est corrigé');
		$this->assertEquals(round(self::HARVEST_EXISTING + 4.0, 1), round(Task::model()->whereId($eTask)->getValue('harvest'), 1), 'et il l\'est en base');

		$this->assertEquals($journalBefore + 2, Harvest::model()->whereTask($eTask)->count(), 'les deux gestes sont au journal');

		$quantities = Harvest::model()
			->select(['quantity'])
			->whereTask($eTask)
			->whereDate(\Clock::date())
			->sort(['id' => SORT_DESC])
			->getCollection()
			->getColumn('quantity');

		$this->assertEquals([-2.0, 6.0], $quantities, 'la correction est une ligne négative, la saisie reste');

	}

	/**
	 * Une correction qui ramène la journée à zéro est le cas limite accepté : c'est ce qu'on fait pour
	 * annuler une saisie du jour. Un retrait de plus est refusé (cf testHarvestRejectsNegativeDay).
	 */
	public function testHarvestAcceptsCancellingTheDay(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eTask = $this->getTaskHarvestFilled();

		$this->callApi('PATCH', 'task/{id}/harvest', body: [
			'quantity' => 3.0,
			'date' => \Clock::date()
		], get: ['id' => $eTask['id']]);

		$response = $this->callApi('PATCH', 'task/{id}/harvest', body: [
			'quantity' => -3.0,
			'date' => \Clock::date()
		], get: ['id' => $eTask['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(round(self::HARVEST_EXISTING, 1), $response['body']['harvest'] ?? NULL, 'le total revient à ce qu\'il était');

	}

	/**
	 * Un retrait massif est refusé.
	 *
	 * C'est la garde de la journée qui parle, pas celle du total : le total étant la somme des
	 * journées, il ne peut pas devenir négatif tant qu'aucune journée ne le devient. La seconde garde
	 * de buildHarvests() ne se déclenche donc que si Task.harvest et le journal ont divergé, ce que
	 * l'API n'a aucun moyen de provoquer : retirée, elle ne fait rougir aucun cas d'ici.
	 */
	public function testHarvestRejectsMassiveRemoval(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eTask = $this->getTaskHarvestFilled();

		$response = $this->callApi('PATCH', 'task/{id}/harvest', body: [
			'quantity' => -1000.0,
			'date' => \Clock::date()
		], get: ['id' => $eTask['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('resource_error', $response['body'][0]['type'] ?? NULL);

	}

	/**
	 * Retirer plus que ce qui a été récolté ce jour-là est refusé, même quand le total de
	 * l'intervention resterait positif : les deux gardes de buildHarvests() sont distinctes, et un
	 * retrait de mille kilos les déclencherait toutes les deux sans dire laquelle a parlé. La
	 * quantité du décor est saisie une semaine avant le jour du cas, pour que le total l'absorbe.
	 */
	public function testHarvestRejectsNegativeDay(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eTask = $this->getTaskHarvestFilled();

		$this->assertTrue(self::HARVEST_EXISTING > 5.0, 'le total de l\'intervention absorbe le retrait');

		$this->callApi('PATCH', 'task/{id}/harvest', body: [
			'quantity' => 2.0,
			'date' => \Clock::date()
		], get: ['id' => $eTask['id']]);

		// La journée passerait à -3 alors que le total resterait au-dessus de zéro
		$response = $this->callApi('PATCH', 'task/{id}/harvest', body: [
			'quantity' => -5.0,
			'date' => \Clock::date()
		], get: ['id' => $eTask['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Task::harvestDates.negative', $response['body'][0]['code'] ?? NULL);

		$this->assertEquals(
			round(self::HARVEST_EXISTING + 2.0, 1),
			round(Task::model()->whereId($eTask)->getValue('harvest'), 1),
			'le refus n\'a rien écrit'
		);

	}

	/**
	 * Une intervention qui n'est pas une récolte n'en reçoit pas, et le refus se lit.
	 *
	 * Sans ce contrôle, TaskLib::buildHarvests() refuserait quand même, mais par une NotExpectedAction
	 * que \ApiRoute::run() rend en 404 unexpected_data : un refus juste, qui ne dit pas ce qui cloche.
	 * C'est cet écart que le cas mesure.
	 */
	public function testHarvestRejectsOtherAction(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eTaskOther = $this->getTask();

		$response = $this->callApi('PATCH', 'task/{id}/harvest', body: [
			'quantity' => 1.0,
			'date' => \Clock::date()
		], get: ['id' => $eTaskOther['id']]);

		// Un fail du module, dont le message vit dans Alert.u.php : levé par une ApiException, le refus sortait dans
		// le texte anglais écrit dans la route
		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Task::harvest.notHarvest', $response['body'][0]['code'] ?? NULL);
		$this->assertTrue(($response['body'][0]['message'] ?? '') !== '', 'le refus porte son message');

	}

	public function testHarvestRequiresQuantityAndDate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eTask = $this->getTaskHarvestFilled();

		$missingQuantity = $this->callApi('PATCH', 'task/{id}/harvest', body: ['date' => \Clock::date()], get: ['id' => $eTask['id']]);
		$missingDate = $this->callApi('PATCH', 'task/{id}/harvest', body: ['quantity' => 1.0], get: ['id' => $eTask['id']]);

		$this->assertEquals('missing_quantity', $missingQuantity['body'][0]['code'] ?? NULL);
		$this->assertEquals('missing_date', $missingDate['body'][0]['code'] ?? NULL);

	}

	/**
	 * Une première récolte sans unité est refusée. Relevé en production le 2026-10-06 sur le panneau
	 * « Compléter la récolte » : harvestUnit est nullable pour les autres interventions, l'unité vide
	 * passait la construction, et la ligne du journal levait en base sur sa colonne unit.
	 */
	public function testHarvestRequiresUnit(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eTask = $this->createTaskHarvest();

		// Sans build() : une intervention de récolte sans unité est l'état que le cas éprouve,
		// celui d'une intervention créée sans culture ou avant qu'on ait choisi son unité.
		Task::model()->update($eTask, ['harvestUnit' => NULL]);

		$response = $this->callApi('PATCH', 'task/{id}/harvest', body: [
			'quantity' => 10.0,
			'date' => \Clock::date()
		], get: ['id' => $eTask['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Task::harvestUnit.check', $response['body'][0]['code'] ?? NULL);
		$this->assertEquals(0, Harvest::model()->whereTask($eTask)->count(), 'le refus n\'a rien mis au journal');

	}

	/**
	 * Une fois l'unité posée, une autre unité est refusée : avant, elle était ignorée et la quantité envoyée en bottes
	 * s'ajoutait au total en kilos. La même unité, ou aucune, reste acceptée.
	 */
	public function testHarvestUnitLocked(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eTask = $this->createTaskHarvest();
		$eTask = Task::model()
			->select(['id', 'harvest', 'harvestUnit'])
			->whereId($eTask)
			->get();

		$this->assertTrue($eTask['harvestUnit'] !== NULL, 'le décor pose une unité sur l\'intervention');

		$unitOther = ($eTask['harvestUnit'] === Task::BUNCH) ? Task::KG : Task::BUNCH;

		$refused = $this->callApi('PATCH', 'task/{id}/harvest', body: [
			'quantity' => 3.0,
			'date' => \Clock::date(),
			'unit' => $unitOther
		], get: ['id' => $eTask['id']]);

		$this->assertEquals(400, $refused['status'], json_encode($refused['body']));
		$this->assertEquals(['Task::harvestUnit.locked'], array_column($refused['body'], 'code'), 'une autre unité est refusée');
		$this->assertEquals(0, Harvest::model()->whereTask($eTask)->count(), 'le refus n\'a rien mis au journal');
		$this->assertEquals($eTask['harvest'], Task::model()->whereId($eTask)->getValue('harvest'), 'le total n\'a pas bougé');

		foreach([['unit' => $eTask['harvestUnit']], []] as $unit) {

			$accepted = $this->callApi('PATCH', 'task/{id}/harvest', body: [
				'quantity' => 1.0,
				'date' => \Clock::date()
			] + $unit, get: ['id' => $eTask['id']]);

			$this->assertEquals(200, $accepted['status'], json_encode($unit).' : '.json_encode($accepted['body']));
			$this->assertEquals($eTask['harvestUnit'], $accepted['body']['harvestUnit'] ?? NULL, 'l\'unité reste celle de l\'intervention');

		}

	}

	/**
	 * Une récolte datée après aujourd'hui est refusée, comme le temps de travail et une intervention faite. Un retrait
	 * sur ce jour reste permis.
	 */
	public function testHarvestFutureRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eTask = $this->createTaskHarvest();

		$response = $this->callApi('PATCH', 'task/{id}/harvest', body: [
			'quantity' => 2.0,
			'date' => toDate(\Clock::timestamp() + 86400)
		], get: ['id' => $eTask['id']]);

		$this->assertEquals(400, $response['status'], json_encode($response['body']));
		$this->assertEquals(['Task::harvestDates.future'], array_column($response['body'], 'code'), 'demain est refusé');

		$zero = $this->callApi('PATCH', 'task/{id}/harvest', body: [
			'quantity' => 0.0,
			'date' => toDate(\Clock::timestamp() + 86400)
		], get: ['id' => $eTask['id']]);

		$this->assertEquals(['Task::harvestDates.future'], array_column($zero['body'], 'code'), 'une quantité nulle sur demain est refusée');
		$this->assertEquals(0, Harvest::model()->whereTask($eTask)->count(), 'le refus n\'a rien mis au journal');

		// Une récolte de demain saisie avant le refus, que la base peut porter, se retire encore.
		$now = \Clock::datetime();
		$tomorrow = toDate(\Clock::timestamp() + 86400);

		$this->setClock($tomorrow.' 10:00:00');
		$this->createHarvest($eTask, 2.0, $tomorrow);
		$this->setClock($now);

		$removed = $this->callApi('PATCH', 'task/{id}/harvest', body: [
			'quantity' => -2.0,
			'date' => $tomorrow
		], get: ['id' => $eTask['id']]);

		$this->assertEquals(200, $removed['status'], 'un retrait sur demain : '.json_encode($removed['body']));
		$this->assertEquals(0.0, (float)Task::model()->whereId($eTask)->getValue('harvest'), 'la récolte de demain est retirée');

	}

	/** La quantité récoltée ne se remplace pas par une modification ordinaire. */
	public function testHarvestIsNotWritableByUpdate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eTask = $this->getTaskHarvestFilled();

		$response = $this->callApi('PUT', 'task/{id}', body: [
			'properties' => ['harvest'],
			'harvest' => 999.0
		], get: ['id' => $eTask['id']]);

		$this->assertDiffer(200, $response['status'], 'la propriété n\'est pas modifiable');
		$this->assertEquals(self::HARVEST_EXISTING, Task::model()->whereId($eTask)->getValue('harvest'), 'le total est intact');

	}

	/**
	 * Une réalisation envoyée à `null` est refusée comme une réalisation absente. Relevé en production
	 * le 2026-10-06 : l'étape `done` attendait un tableau, et le `null` d'un corps JSON la faisait lever
	 * au lieu de répondre une erreur de validation.
	 */
	public function testUpdateRejectsNullDone(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eTask = $this->getTaskHarvestFilled();

		$response = $this->callApi('PUT', 'task/{id}', body: [
			'properties' => ['done'],
			'done' => NULL
		], get: ['id' => $eTask['id']]);

		$this->assertEquals(400, $response['status'], 'la réalisation nulle est refusée');
		$this->assertEquals($eTask['doneWeek'], Task::model()->whereId($eTask)->getValue('doneWeek'), 'la semaine de réalisation est intacte');

	}

	/**
	 * Une réalisation envoyée en chaîne, et non en `{"week": …}` ou `{"date": …}`, est refusée. Relevé en
	 * production le 2026-11-10 : l'étape `done` déclare un tableau, et build() lui passait la chaîne,
	 * ce qui faisait lever PHP au lieu de répondre une erreur de validation.
	 */
	public function testUpdateRejectsStringDone(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eTask = $this->getTaskHarvestFilled();

		$response = $this->callApi('PUT', 'task/{id}', body: [
			'properties' => ['done'],
			'done' => $this->getSeason().'-W20'
		], get: ['id' => $eTask['id']]);

		$this->assertEquals(400, $response['status'], 'la réalisation en chaîne est refusée');
		$this->assertEquals($eTask['doneWeek'], Task::model()->whereId($eTask)->getValue('doneWeek'), 'la semaine de réalisation est intacte');

	}

	/** Le corps d'une intervention à faire sur la mise en culture du décor, tel que l'API l'attend. */
	private function getCreateBody(Cultivation $eCultivation): array {

		return [
			'status' => Task::TODO,
			'category' => $this->getCategoryCulture()['id'],
			'series' => $eCultivation['series']['id'],
			'cultivation' => $eCultivation['id'],
			'action' => $this->getAction(ACTION_PLANTATION)['id'],
			'methods' => [],
			'tools' => [],
			'products' => [],
			'description' => 'Créée par l\'API',
			'harvestSize' => NULL,
			'harvestUnit' => NULL,
			'fertilizer' => NULL,
			'treatment' => NULL,
			'variety' => NULL,
			'planned' => ['week' => $this->getSeason().'-W20'],
			'timeExpected' => NULL
		];

	}

	/**
	 * Une date prévue envoyée en chaîne est refusée comme une réalisation en chaîne
	 * (testUpdateRejectsStringDone()). Relevé sur le bac à sable le 25/11 : l'étape `planned` déclarait
	 * encore un tableau, et POST task répondait 500.
	 */
	public function testRejectsStringPlanned(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eCultivation = $this->getCultivation();

		$create = $this->callApi('POST', 'task', body: ['planned' => $this->getSeason().'-W20'] + $this->getCreateBody($eCultivation));

		$this->assertEquals(400, $create['status'], json_encode($create['body']));
		$this->assertEquals('Task::planned.check', $create['body'][0]['code'] ?? NULL);

		$eTask = $this->callApi('POST', 'task', body: $this->getCreateBody($eCultivation))['body'];

		$update = $this->callApi('PUT', 'task/{id}', body: [
			'properties' => ['planned'],
			'planned' => $this->getSeason().'-W21'
		], get: ['id' => $eTask['id']]);

		$this->assertEquals(400, $update['status'], json_encode($update['body']));
		$this->assertEquals($this->getSeason().'-W20', Task::model()->whereId($eTask['id'])->getValue('plannedWeek'), 'la semaine prévue est intacte');

	}

	/** L'écran tient le statut, la catégorie et la série de sa page : l'API les lit dans le corps. */
	public function testCreate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eCultivation = $this->getCultivation();

		$response = $this->callApi('POST', 'task', body: $this->getCreateBody($eCultivation));

		$this->assertEquals(201, $response['status']);
		$this->assertEquals($eCultivation['series']['id'], $response['body']['series'] ?? NULL);
		$this->assertEquals($eCultivation['id'], $response['body']['cultivation'] ?? NULL);
		$this->assertEquals($this->getSeason().'-W20', $response['body']['plannedWeek'] ?? NULL);
		$this->assertEquals(Task::TODO, $response['body']['status'] ?? NULL);

	}

	/**
	 * Les compléments du registre phytosanitaire sont venus après l'ouverture de l'API : un client qui ne
	 * les connaît pas crée et modifie en entier sans les envoyer, sans effacer ceux qu'un autre a posés, et
	 * celui qui les envoie les enregistre.
	 */
	public function testTreatmentComplementsOptional(): void {

		if($this->requireDecor() === FALSE or $this->requireAction(ACTION_TRAITEMENT) === FALSE) {
			return;
		}

		$body = [
			'action' => $this->getAction(ACTION_TRAITEMENT)['id'],
			'treatment' => ['dose' => 2.0, 'unit' => 'kg/ha', 'water' => NULL],
		] + $this->getCreateBody($this->getCultivation());

		$response = $this->callApi('POST', 'task', body: $body);
		$this->assertEquals(201, $response['status'], 'une création sans les compléments passe');

		$response = $this->callApi('POST', 'task', body: [
			'treatmentStart' => '08:30',
			'treatmentStop' => '09:15',
			'treatmentReentry' => 6,
			'treatmentBbch' => 61,
		] + $body);

		if($this->assertEquals(201, $response['status'], 'une création avec les compléments passe') === FALSE) {
			return;
		}

		$id = $response['body']['id'];
		$columns = ['treatmentStart', 'treatmentStop', 'treatmentReentry', 'treatmentBbch'];
		$expected = ['08:30:00', '09:15:00', 6, 61];

		$this->assertEquals($expected, array_values(Task::model()->select($columns)->whereId($id)->get()->extracts($columns)), 'les compléments créés');

		$response = $this->callApi('PUT', 'task/{id}', body: ['description' => 'Modifiée par l\'API'] + $body, get: ['id' => $id]);

		$this->assertEquals(200, $response['status'], 'une modification complète sans les compléments passe');
		$this->assertEquals($expected, array_values(Task::model()->select($columns)->whereId($id)->get()->extracts($columns)), 'les compléments restent');

		$response = $this->callApi('PUT', 'task/{id}', body: [
			'properties' => ['treatmentBbch'],
			'treatmentBbch' => 65,
		], get: ['id' => $id]);

		$this->assertEquals(200, $response['status'], 'une modification qui nomme un complément passe');
		$this->assertEquals(65, Task::model()->whereId($id)->getValue('treatmentBbch'), 'le complément nommé est modifié');

		$response = $this->callApi('PUT', 'task/{id}', body: ['action' => $this->getAction(ACTION_PLANTATION)['id'], 'treatment' => NULL] + $body, get: ['id' => $id]);

		$this->assertEquals(200, $response['status'], 'une modification complète qui quitte le traitement passe');
		$this->assertEquals([NULL, NULL, NULL, NULL], array_values(Task::model()->select($columns)->whereId($id)->get()->extracts($columns)), 'les compléments partent avec le traitement, comme au web');

		// L'étape `order` de la fin lit le début, qui n'est pas dans le corps
		$response = $this->callApi('POST', 'task', body: ['treatmentStop' => '09:15'] + $body);

		if($this->assertEquals(201, $response['status'], 'une création avec la fin seule passe') === FALSE) {
			return;
		}

		$this->assertEquals([NULL, '09:15:00', NULL, NULL], array_values(Task::model()->select($columns)->whereId($response['body']['id'])->get()->extracts($columns)), 'seule la fin est créée');

	}

	/**
	 * Une modification qui ne nomme que l'action fait comme le web quand elle quitte un traitement ou une
	 * fertilisation : ce qui ne décrivait que l'ancienne action part avec elle, et le reste demeure.
	 */
	public function testActionChangeAloneClearsWhatOnlyTheOldActionDescribes(): void {

		if(
			$this->requireDecor() === FALSE or
			$this->requireAction(ACTION_TRAITEMENT) === FALSE or
			$this->requireAction(ACTION_FERTILISATION) === FALSE
		) {
			return;
		}

		$columns = ['treatment', 'treatmentStart', 'treatmentStop', 'treatmentReentry', 'treatmentBbch', 'description'];

		$response = $this->callApi('POST', 'task', body: [
			'action' => $this->getAction(ACTION_TRAITEMENT)['id'],
			'treatment' => ['dose' => 2.0, 'unit' => 'kg/ha', 'water' => NULL],
			'treatmentStart' => '08:30',
			'treatmentStop' => '09:15',
			'treatmentReentry' => 6,
			'treatmentBbch' => 61,
		] + $this->getCreateBody($this->getCultivation()));

		if($this->assertEquals(201, $response['status'], 'le traitement est créé') === FALSE) {
			return;
		}

		$id = $response['body']['id'];

		$response = $this->callApi('PUT', 'task/{id}', body: [
			'properties' => ['action'],
			'action' => $this->getAction(ACTION_TRAITEMENT)['id'],
		], get: ['id' => $id]);

		$this->assertEquals(200, $response['status'], 'garder le traitement passe');
		$eTask = Task::model()->select($columns)->whereId($id)->get();

		$this->assertEquals(
			[2.0, '08:30:00', '09:15:00', 6, 61],
			[$eTask['treatment']['dose'], $eTask['treatmentStart'], $eTask['treatmentStop'], $eTask['treatmentReentry'], $eTask['treatmentBbch']],
			'un traitement qui reste un traitement garde sa dose et ses compléments'
		);

		$response = $this->callApi('PUT', 'task/{id}', body: [
			'properties' => ['action'],
			'action' => $this->getAction(ACTION_PLANTATION)['id'],
		], get: ['id' => $id]);

		$this->assertEquals(200, $response['status'], 'quitter le traitement par l\'action seule passe');
		$this->assertEquals(
			[NULL, NULL, NULL, NULL, NULL, 'Créée par l\'API'],
			array_values(Task::model()->select($columns)->whereId($id)->get()->extracts($columns)),
			'le traitement et ses compléments partent avec l\'action, la description reste'
		);

		$response = $this->callApi('POST', 'task', body: [
			'action' => $this->getAction(ACTION_FERTILISATION)['id'],
			'fertilizer' => ['n' => 10, 'p' => NULL, 'k' => NULL, 'mgo' => NULL],
		] + $this->getCreateBody($this->getCultivation()));

		if($this->assertEquals(201, $response['status'], 'la fertilisation est créée') === FALSE) {
			return;
		}

		$id = $response['body']['id'];

		$response = $this->callApi('PUT', 'task/{id}', body: [
			'properties' => ['action'],
			'action' => $this->getAction(ACTION_PLANTATION)['id'],
		], get: ['id' => $id]);

		$this->assertEquals(200, $response['status'], 'quitter la fertilisation par l\'action seule passe');
		$this->assertEquals(NULL, Task::model()->whereId($id)->getValue('fertilizer'), 'les apports partent avec l\'action');

		// Une action refusée ne fait rien dire aux propriétés que le client n'a pas nommées.
		$response = $this->callApi('PUT', 'task/{id}', body: [
			'properties' => ['action'],
			'action' => 0,
		], get: ['id' => $id]);

		$this->assertEquals(400, $response['status'], 'une action inconnue est refusée');
		$this->assertEquals(['Task::action.usable'], array_column($response['body'], 'code'), 'seule l\'action est en erreur');

	}

	/**
	 * Un traitement créé avec une part la garde quand une mise à jour envoie la dose sans elle, comme le
	 * panneau du registre : une clé absente de `treatment` garde sa valeur.
	 */
	public function testTreatmentPartKept(): void {

		if($this->requireDecor() === FALSE or $this->requireAction(ACTION_TRAITEMENT) === FALSE) {
			return;
		}

		$response = $this->callApi('POST', 'task', body: [
			'action' => $this->getAction(ACTION_TRAITEMENT)['id'],
			'treatment' => ['dose' => 2.0, 'unit' => 'kg/ha', 'water' => NULL, 'part' => 30],
		] + $this->getCreateBody($this->getCultivation()));

		if($this->assertEquals(201, $response['status'], 'le traitement est refusé') === FALSE) {
			return;
		}

		$this->assertEquals(30.0, $response['body']['treatment']['part'] ?? NULL, 'la part créée');

		$response = $this->callApi('PUT', 'task/{id}', body: [
			'properties' => ['treatment'],
			'treatment' => ['dose' => 3.0, 'unit' => 'kg/ha'],
		], get: ['id' => $response['body']['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals([3.0, 30.0], [$response['body']['treatment']['dose'] ?? NULL, $response['body']['treatment']['part'] ?? NULL], 'la dose change, la part reste');

	}

	/** Les avertissements PHP levés par le geste : une lecture fautive en lève un et la route répond quand même. */
	private function getWarnings(\Closure $callback): array {

		$warnings = [];

		set_error_handler(function(int $level, string $message, string $file, int $line) use(&$warnings): bool {
			$warnings[] = $message.' ('.basename($file).':'.$line.')';
			return TRUE;
		});

		try {
			$callback();
		} finally {
			restore_error_handler();
		}

		return $warnings;

	}

	/** Un produit d'une autre structure, que rien ne doit pouvoir poser sur une intervention, ne donne pas sa dose. */
	public function testPrepareTreatmentIsScopedToStructure(): void {

		if($this->requireDecor() === FALSE or $this->requireAction(ACTION_TRAITEMENT) === FALSE or $this->requireStructureForeign() === FALSE) {
			return;
		}

		$eTool = $this->createPhyto(['dose' => 2.0]);

		// Un témoin que build() refuserait à cette structure : il n'existe que pour porter une autre structure.
		$eToolForeign = new \work\Tool($eTool->extracts(['action', 'routineName', 'routineValue']) + [
			'structure' => $this->getStructureForeign(),
			'name' => 'Produit '.uniqid(),
			'status' => \work\Tool::ACTIVE,
		]);
		\work\Tool::model()->insert($eToolForeign);

		$treatment = function(\work\Tool $eToolProduct): ?array {

			$eTask = new Task([
				'structure' => $this->eStructure,
				'action' => $this->getAction(ACTION_TRAITEMENT),
				'products' => [$eToolProduct['id']],
				'treatment' => NULL,
			]);

			new \ReflectionMethod(TaskLib::class, 'prepareTreatment')->invoke(NULL, $eTask);

			return $eTask['treatment'];

		};

		$this->assertEquals(2.0, $treatment($eTool)['dose'] ?? NULL, 'le produit de la structure');
		$this->assertEquals(NULL, $treatment($eToolForeign), 'le produit d\'une autre structure');

	}

	/** Une intervention de traitement créée par l'API, ou NULL quand la création est refusée. */
	private function createTreatment(array $body, array $treatment): ?int {

		$response = $this->callApi('POST', 'task', body: ['treatment' => $treatment] + $body);

		return $this->assertEquals(201, $response['status'], 'le traitement est refusé') ? $response['body']['id'] : NULL;

	}

	/** Un produit phyto de la structure, créé comme celui d'un test de traitement. */
	private function createPhyto(array $routineValue = []): \work\Tool {

		// Sans build(), qui déduit `readyToUse` du catalogue (RoutineLib::checkPhyto()) : le test veut un produit prêt à l'emploi sans AMM.
		$eTool = \work\ToolLib::getNewTool($this->eStructure, 'phyto');
		$eTool->merge([
			'name' => 'Produit '.uniqid(),
			'routineValue' => $routineValue + ['amm' => NULL, 'dose' => 1.0, 'unit' => 'kg/ha', 'water' => NULL, 'functions' => NULL, 'formulation' => NULL, 'organic' => FALSE, 'readyToUse' => FALSE]
		]);
		\work\ToolLib::create($eTool);

		return $eTool;

	}

	/** Des AMM du catalogue qu'aucun produit de la structure ne porte. */
	private function getAmmsFree(int $number): array {

		$ammsTool = \work\Tool::model()
			->select('routineValue')
			->whereStructure($this->eStructure)
			->whereRoutineName('phyto')
			->getCollection()
			->makeArray(fn($eTool) => $eTool['routineValue']['amm'] ?? NULL);

		return \reference\Phyto::model()
			->select('amm')
			->whereAmm('NOT IN', $ammsTool, if: $ammsTool !== [])
			->sort(['amm' => SORT_ASC])
			->getCollection(0, $number)
			->getColumn('amm');

	}

	/**
	 * La dose et la bouillie gardées décrivent le produit de l'intervention : un corps qui change de produit sans
	 * les nommer ne les reporte ni sur l'intervention, ni sur le produit, ni sur un produit créé pour l'occasion.
	 */
	public function testTreatmentProductChanged(): void {

		if($this->requireDecor() === FALSE or $this->requireAction(ACTION_TRAITEMENT) === FALSE) {
			return;
		}

		$amms = $this->getAmmsFree(2);

		if($this->assertDecorPresent(count($amms) === 2, 'le catalogue porte deux produits que la structure n\'a pas') === FALSE) {
			return;
		}

		$eTool = $this->createPhyto(['dose' => 2.0, 'water' => 300]);
		$eToolOther = $this->createPhyto();
		$eToolReady = $this->createPhyto(['readyToUse' => TRUE]);

		$treatment = ['dose' => 2.0, 'unit' => 'kg/ha', 'water' => 300, 'part' => 30];
		$body = ['action' => $this->getAction(ACTION_TRAITEMENT)['id'], 'products' => [$eTool['id']]] + $this->getCreateBody($this->getCultivation());

		$id = $this->createTreatment($body, $treatment);

		if($id === NULL) {
			return;
		}

		$put = function(array $bodyUpdate) use($id, $treatment, $eTool): array {

			// Sans build(), qui validerait ce traitement et ce produit déjà valides : chaque essai repart du même.
			Task::model()->whereId($id)->update(['treatment' => $treatment, 'products' => [$eTool['id']]]);

			return $this->callApi('PUT', 'task/{id}', body: $bodyUpdate, get: ['id' => $id]);

		};

		$read = fn() => Task::model()->select('treatment')->whereId($id)->get()['treatment'];
		$dose = ['dose' => 3.0, 'unit' => 'kg/ha'];

		// Une dose nommée, la bouillie ne suit pas
		foreach([
			'liste' => ['properties' => ['products', 'treatment'], 'products' => [$eToolOther['id']], 'treatment' => $dose],
			'modification complète' => ['products' => [$eToolOther['id']], 'treatment' => $dose] + $body,
			'prêt à l\'emploi' => ['properties' => ['products', 'treatment'], 'products' => [$eToolReady['id']], 'treatment' => $dose],
		] as $case => $bodyUpdate) {

			$response = $put($bodyUpdate);

			$this->assertEquals(200, $response['status'], $case);
			$this->assertEquals([3.0, NULL], [$read()['dose'], $read()['water']], $case);

		}

		$this->assertEquals(NULL, \work\ToolLib::getById($eToolOther['id'])['routineValue']['water'], 'le nouveau produit ne prend pas la bouillie de l\'ancien');

		$response = $put(['properties' => ['products', 'treatment'], 'products' => ['amm-'.$amms[0]], 'treatment' => ['dose' => 5.0, 'unit' => 'L/ha']]);

		$this->assertEquals(200, $response['status'], 'un produit du catalogue');
		$this->assertEquals(NULL, \work\ToolLib::getPhytoByAmm($this->eStructure, $amms[0])['routineValue']['water'], 'le produit créé ne prend pas la bouillie de l\'ancien');

		// Rien de nommé, la dose ne suit pas non plus
		$response = $put(['properties' => ['products', 'treatment'], 'products' => [$eToolOther['id']], 'treatment' => ['part' => 50]]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals([NULL, NULL, NULL, 50.0], [$read()['dose'], $read()['unit'], $read()['water'], $read()['part']], 'un autre produit, la part seule');

		$response = $put(['properties' => ['products', 'treatment'], 'products' => ['amm-'.$amms[1]], 'treatment' => ['part' => 50]]);

		$this->assertEquals(400, $response['status'], 'un produit créé exige sa dose');
		$this->assertEquals('Task::treatment.newProduct', $response['body'][0]['code'] ?? NULL);
		$this->assertTrue(\work\ToolLib::getPhytoByAmm($this->eStructure, $amms[1])->empty(), 'le produit n\'est pas créé');

		// Une dose nommée sans unité : celle de l'ancien produit ne la mesure pas
		foreach([
			'clé absente' => ['dose' => 3.0],
			'clé nulle' => ['dose' => 3.0, 'unit' => NULL],
		] as $case => $treatmentUpdate) {

			$response = $put(['properties' => ['products', 'treatment'], 'products' => [$eToolOther['id']], 'treatment' => $treatmentUpdate]);

			$this->assertEquals(400, $response['status'], 'un autre produit, '.$case);
			$this->assertEquals(['Task::treatment.unit'], array_column($response['body'], 'code'), $case);
			$this->assertEquals([2.0, 'kg/ha', 300], [$read()['dose'], $read()['unit'], $read()['water']], 'le refus n\'écrit rien, '.$case);

		}

		$response = $put(['properties' => ['products', 'treatment'], 'products' => [], 'treatment' => ['dose' => 3.0]]);

		$this->assertEquals(400, $response['status'], 'le produit retiré, une dose sans unité');
		$this->assertEquals(['Task::treatment.unit'], array_column($response['body'], 'code'));
		$this->assertEquals([[$eTool['id']], 2.0], [Task::model()->select('products')->whereId($id)->get()['products'], $read()['dose']], 'le refus n\'écrit rien');

		$response = $put(['properties' => ['products', 'treatment'], 'products' => [], 'treatment' => ['dose' => 3.0, 'unit' => 'L/ha']]);

		$this->assertEquals(200, $response['status'], 'le produit retiré, une dose et son unité');
		$this->assertEquals([3.0, 'L/ha', NULL], [$read()['dose'], $read()['unit'], $read()['water']]);

		$response = $put(['properties' => ['products', 'treatment'], 'products' => ['amm-'.$amms[1]], 'treatment' => ['dose' => 3.0]]);

		$this->assertEquals(400, $response['status'], 'un produit créé ne prend pas l\'unité de l\'ancien');
		$this->assertEquals('Task::treatment.unit', $response['body'][0]['code'] ?? NULL);
		$this->assertTrue(\work\ToolLib::getPhytoByAmm($this->eStructure, $amms[1])->empty(), 'le produit n\'est pas créé');

		// Le produit reposé tel quel ne change rien
		$response = $put(['properties' => ['products', 'treatment'], 'products' => [$eTool['id']], 'treatment' => $dose]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(300, $read()['water'], 'le même produit garde la bouillie');

		$response = $put(['properties' => ['treatment'], 'treatment' => $dose]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(300, $read()['water'], 'un corps qui ne nomme pas les produits garde la bouillie');

		// Les formes que l'étape `products` lit comme ce même produit
		foreach([(string)$eTool['id'], $eTool['id'], [(string)$eTool['id']], ['', $eTool['id']]] as $products) {

			$response = $put(['properties' => ['products', 'treatment'], 'products' => $products, 'treatment' => $dose]);

			$this->assertEquals(200, $response['status']);
			$this->assertEquals(300, $read()['water'], 'le même produit, écrit '.json_encode($products));

		}

	}

	/**
	 * Un corps qui change de produit sans nommer `treatment` efface la dose et la bouillie : gardées, le corps partiel
	 * suivant, qui ne voit plus le changement, les écrirait sur le nouveau produit. Ce qui ne change pas de produit garde.
	 */
	public function testProductsAloneChanged(): void {

		if($this->requireDecor() === FALSE or $this->requireAction(ACTION_TRAITEMENT) === FALSE or $this->requireStructureForeign() === FALSE) {
			return;
		}

		$amms = $this->getAmmsFree(2);

		if($this->assertDecorPresent(count($amms) === 2, 'le catalogue porte deux produits que la structure n\'a pas') === FALSE) {
			return;
		}

		$eTool = $this->createPhyto(['dose' => 2.0, 'water' => 300, 'amm' => $amms[0]]);
		$eToolOther = $this->createPhyto();
		$eToolReady = $this->createPhyto(['readyToUse' => TRUE]);

		$treatment = ['dose' => 2.0, 'unit' => 'kg/ha', 'water' => 300, 'part' => 30];
		$body = ['action' => $this->getAction(ACTION_TRAITEMENT)['id'], 'products' => [$eTool['id']]] + $this->getCreateBody($this->getCultivation());

		$id = $this->createTreatment($body, $treatment);

		if($id === NULL) {
			return;
		}

		$put = function(mixed $products, array $bodyUpdate = ['properties' => ['products']]) use($id, $treatment, $eTool): array {

			// Sans build(), qui validerait ce traitement et ce produit déjà valides : chaque essai repart du même.
			Task::model()->whereId($id)->update(['treatment' => $treatment, 'products' => [$eTool['id']]]);

			return $this->callApi('PUT', 'task/{id}', body: ['products' => $products] + $bodyUpdate, get: ['id' => $id]);

		};

		$read = fn() => Task::model()->select('products', 'treatment')->whereId($id)->get();
		$state = fn() => [$read()['treatment']['dose'], $read()['treatment']['unit'], $read()['treatment']['water'], (float)$read()['treatment']['part']];
		$cleared = [NULL, NULL, NULL, 30.0];
		$kept = [2.0, 'kg/ha', 300, 30.0];

		// Le défaut que la règle ferme, en deux appels : la bouillie de l'ancien produit n'arrive jamais sur le nouveau
		$response = $put([$eToolOther['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals([$eToolOther['id']], $read()['products'], 'le produit change');
		$this->assertEquals($cleared, $state(), 'un autre produit efface dose et bouillie, la part reste');

		$response = $this->callApi('PUT', 'task/{id}', body: ['properties' => ['treatment'], 'treatment' => ['part' => 50]], get: ['id' => $id]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals([NULL, NULL, 50.0], [$read()['treatment']['dose'], $read()['treatment']['water'], $read()['treatment']['part']], 'le corps partiel suivant');
		$this->assertEquals(NULL, \work\ToolLib::getById($eToolOther['id'])['routineValue']['water'], 'le nouveau produit ne prend pas la bouillie de l\'ancien');

		// La dose se renvoie avec le produit
		$response = $this->callApi('PUT', 'task/{id}', body: ['properties' => ['treatment'], 'treatment' => ['dose' => 3.0, 'unit' => 'L/ha']], get: ['id' => $id]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals([3.0, 'L/ha'], [$read()['treatment']['dose'], $read()['treatment']['unit']], 'la dose renvoyée');

		// Un premier produit posé sur une intervention qui n'en avait pas : la dose et la bouillie ne décrivent pas ce
		// produit, et le corps partiel suivant les y écrirait de même. Sans build() : chaque essai repart du même traitement,
		// que le cas veut sans produit.
		Task::model()->whereId($id)->update(['treatment' => $treatment, 'products' => []]);

		$response = $this->callApi('PUT', 'task/{id}', body: ['properties' => ['products'], 'products' => [$eToolOther['id']]], get: ['id' => $id]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals([[$eToolOther['id']], $cleared], [$read()['products'], $state()], 'un premier produit efface dose et bouillie, la part reste');

		$response = $this->callApi('PUT', 'task/{id}', body: ['properties' => ['treatment'], 'treatment' => ['part' => 50]], get: ['id' => $id]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(NULL, \work\ToolLib::getById($eToolOther['id'])['routineValue']['water'], 'le premier produit ne prend pas la bouillie');

		// Les autres formes d'un changement
		$response = $put([$eToolReady['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($cleared, $state(), 'un produit prêt à l\'emploi');

		$response = $put([]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals([[], $cleared], [$read()['products'], $state()], 'le produit retiré');

		$response = $put([$eToolOther['id']], ['properties' => ['products', 'description'], 'description' => 'Modifiée par l\'API']);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($cleared, $state(), 'une liste qui nomme autre chose que treatment');

		$response = $put([$eToolOther['id']], ['properties' => ['action', 'products'], 'action' => $body['action']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($cleared, $state(), 'l\'action reposée');

		// Un produit à créer ne reçoit pas les valeurs de l'ancien, et se refuse sans dose
		$response = $put(['amm-'.$amms[1]]);

		$this->assertEquals(400, $response['status'], 'une AMM sans produit');
		$this->assertEquals('Task::treatment.newProduct', $response['body'][0]['code'] ?? NULL);
		$this->assertTrue(\work\ToolLib::getPhytoByAmm($this->eStructure, $amms[1])->empty(), 'le produit n\'est pas créé');
		$this->assertEquals($kept, $state(), 'le refus n\'écrit rien');

		$response = $this->callApi('PUT', 'task/{id}', body: ['properties' => ['products'], 'products' => ['new'], 'productNew' => ['name' => 'Produit '.uniqid()]], get: ['id' => $id]);

		$this->assertEquals(400, $response['status'], 'un produit créé par son nom');
		$this->assertEquals($kept, $state(), 'le refus n\'écrit rien');

		// Ce que l'étape `products` lit comme ce même produit garde tout
		foreach([
			[$eTool['id']],
			[(string)$eTool['id']],
			$eTool['id'],
			['', $eTool['id']],
			[$eTool['id'], $eTool['id']],
			[$eTool['id'], $eToolOther['id']],
			['amm-'.$amms[0]],
		] as $products) {

			$response = $put($products);

			$this->assertEquals(200, $response['status']);
			$this->assertEquals([[$eTool['id']], $kept], [$read()['products'], $state()], 'le même produit, écrit '.json_encode($products));

		}

		// Deux produits portés : le premier reposé ne change rien. Sans build(), dont l'étape coupe à un seul produit et
		// ne peut donc pas monter cet état, que le cas éprouve.
		Task::model()->whereId($id)->update(['treatment' => $treatment, 'products' => [$eTool['id'], $eToolOther['id']]]);

		$response = $this->callApi('PUT', 'task/{id}', body: ['properties' => ['products'], 'products' => [$eTool['id'], $eToolOther['id']]], get: ['id' => $id]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($kept, $state(), 'deux produits portés, reposés');

		// Une modification complète exige la clé `treatment`, et seul `null` l'efface entier : rien n'y est complété
		$response = $put([$eToolOther['id']], array_diff_key($body, ['treatment' => TRUE]));

		$this->assertEquals(400, $response['status'], 'une modification complète sans la clé');
		$this->assertTrue(in_array('Task::treatment.missing', array_column($response['body'], 'code'), TRUE), 'le refus nomme la clé');
		$this->assertEquals([[$eTool['id']], $kept], [$read()['products'], $state()], 'le refus n\'écrit rien');

		$response = $put([$eToolOther['id']], ['treatment' => NULL] + $body);

		$this->assertEquals(200, $response['status'], 'une modification complète, traitement nul');
		$this->assertEquals(NULL, $read()['treatment'], 'une modification complète, traitement nul');

		// Un id que l'étape écarte retire le produit, comme avant, et n'en change pas : rien ne s'efface
		// Un témoin que build() refuserait à cette structure : il n'existe que pour porter une autre structure.
		$eToolForeign = new \work\Tool($eTool->extracts(['action', 'routineName', 'routineValue']) + [
			'structure' => $this->getStructureForeign(),
			'name' => 'Produit '.uniqid(),
			'status' => \work\Tool::ACTIVE,
		]);
		\work\Tool::model()->insert($eToolForeign);

		foreach([
			'une autre structure' => [$eToolForeign['id']],
			'un id inconnu' => [PHP_INT_MAX],
		] as $case => $products) {

			$response = $put($products);

			$this->assertEquals(200, $response['status'], $case);
			$this->assertEquals([[], $kept], [$read()['products'], $state()], $case);

			$response = $put($products, ['properties' => ['products', 'treatment'], 'treatment' => ['dose' => 3.0]]);

			$this->assertEquals(200, $response['status'], $case.', une dose sans unité');
			$this->assertEquals([[], [3.0, 'kg/ha', 300, 30.0]], [$read()['products'], $state()], $case.', une dose sans unité');

		}

		// Une chaîne n'est pas une référence : elle est refusée sous le nom du champ, et rien ne s'efface
		$response = $put(['abc']);

		$this->assertEquals(400, $response['status'], 'une chaîne');
		$this->assertEquals('Task::products.type', $response['body'][0]['code'] ?? NULL, 'une chaîne');
		$this->assertEquals([[$eTool['id']], $kept], [$read()['products'], $state()], 'une chaîne, le refus n\'écrit rien');

		// Quitter le traitement en changeant de produit efface tout, comme quitter le traitement seul
		$response = $put([$eToolOther['id']], ['properties' => ['action', 'products'], 'action' => $this->getAction(ACTION_PLANTATION)['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(NULL, $read()['treatment'], 'quitter le traitement');

	}

	/**
	 * Le cas courant : un traitement sans part ni surface ne laisse rien quand un changement de produit efface dose et
	 * bouillie. Sur l'intervention devenue sans traitement, un corps qui ne nomme pas `treatment` n'a aucune dose à donner
	 * à un produit à créer : c'est un refus du contrat, pas une erreur du serveur.
	 */
	public function testProductsAloneChangedWithoutPart(): void {

		if($this->requireDecor() === FALSE or $this->requireAction(ACTION_TRAITEMENT) === FALSE) {
			return;
		}

		$amms = $this->getAmmsFree(2);

		if($this->assertDecorPresent(count($amms) === 2, 'le catalogue porte deux produits que la structure n\'a pas') === FALSE) {
			return;
		}

		$eTool = $this->createPhyto(['dose' => 2.0, 'water' => 300]);
		$eToolOther = $this->createPhyto();

		$body = ['action' => $this->getAction(ACTION_TRAITEMENT)['id'], 'products' => [$eTool['id']]] + $this->getCreateBody($this->getCultivation());

		$id = $this->createTreatment($body, ['dose' => 2.0, 'unit' => 'kg/ha', 'water' => 300]);

		if($id === NULL) {
			return;
		}

		$read = fn() => Task::model()->select('products', 'treatment')->whereId($id)->get();

		$this->assertEquals(NULL, $read()['treatment']['part'], 'le décor n\'a pas de part');
		$this->assertEquals(NULL, $read()['treatment']['area'], 'le décor n\'a pas de surface');

		$response = $this->callApi('PUT', 'task/{id}', body: ['properties' => ['products'], 'products' => [$eToolOther['id']]], get: ['id' => $id]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(NULL, $response['body']['treatment'], 'la réponse rend un traitement nul');
		$this->assertEquals([[$eToolOther['id']], NULL], [$read()['products'], $read()['treatment']], 'il ne reste rien du traitement');

		$productNew = ['name' => 'Produit '.uniqid()];
		$unwritten = [[$eToolOther['id']], NULL];

		$response = $this->callApi('PUT', 'task/{id}', body: ['properties' => ['products'], 'products' => ['amm-'.$amms[0]]], get: ['id' => $id]);

		$this->assertEquals(400, $response['status'], 'une AMM sans produit, sans traitement ni treatment nommé');
		$this->assertEquals('Task::treatment.newProduct', $response['body'][0]['code'] ?? NULL);
		$this->assertTrue(\work\ToolLib::getPhytoByAmm($this->eStructure, $amms[0])->empty(), 'le produit n\'est pas créé');
		$this->assertEquals($unwritten, [$read()['products'], $read()['treatment']], 'le refus n\'écrit rien');

		// `productNew` est le nom que pose l'écran pour créer le produit : l'API ne le connaît pas
		$response = $this->callApi('PUT', 'task/{id}', body: ['properties' => ['products'], 'products' => ['new'], 'productNew' => $productNew], get: ['id' => $id]);

		$this->assertEquals(400, $response['status'], 'un produit créé par son nom');
		$this->assertEquals('property_unknown', $response['body'][0]['code'] ?? NULL);
		$this->assertTrue(\work\Tool::model()->whereStructure($this->eStructure)->whereName($productNew['name'])->exists() === FALSE, 'le produit n\'est pas créé');
		$this->assertEquals($unwritten, [$read()['products'], $read()['treatment']], 'le refus n\'écrit rien');

		// Une AMM hors du catalogue reste refusée pour ce qu'elle est
		$response = $this->callApi('PUT', 'task/{id}', body: ['properties' => ['products'], 'products' => ['amm-0']], get: ['id' => $id]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Task::products.action', $response['body'][0]['code'] ?? NULL);

		// Le même produit, avec la dose qu'il réclame
		$response = $this->callApi('PUT', 'task/{id}', body: ['properties' => ['products', 'treatment'], 'products' => ['amm-'.$amms[0]], 'treatment' => ['dose' => 3.0, 'unit' => 'L/ha']], get: ['id' => $id]);

		$this->assertEquals(200, $response['status']);

		$eToolCreated = \work\ToolLib::getPhytoByAmm($this->eStructure, $amms[0]);

		$this->assertEquals([[$eToolCreated['id']], 3.0, 'L/ha'], [$read()['products'], $read()['treatment']['dose'], $read()['treatment']['unit']], 'le produit est créé avec sa dose');

		// L'intervention enregistrée sans traitement dès le départ : le même refus, sans changement de produit avant lui
		$idEmpty = $this->createTreatment(['products' => []] + $body, []);

		if($idEmpty === NULL) {
			return;
		}

		$this->assertEquals(NULL, Task::model()->select('treatment')->whereId($idEmpty)->get()['treatment'], 'le décor n\'a pas de traitement');

		$response = $this->callApi('PUT', 'task/{id}', body: ['properties' => ['products'], 'products' => ['amm-'.$amms[1]]], get: ['id' => $idEmpty]);

		$this->assertEquals(400, $response['status'], 'une intervention sans traitement');
		$this->assertEquals('Task::treatment.newProduct', $response['body'][0]['code'] ?? NULL);
		$this->assertTrue(\work\ToolLib::getPhytoByAmm($this->eStructure, $amms[1])->empty(), 'le produit n\'est pas créé');

	}

	/**
	 * `productNew` et `productQuery` sont des clés du formulaire de l'écran, sans type garanti dans un
	 * corps d'API : elles se refusent en 400, quelle que soit leur forme, sans rien écrire, au lieu
	 * d'interrompre la requête. Le refus d'un produit nouveau sans ces clés reste celui de l'écran.
	 */
	public function testProductNewNotAnArray(): void {

		if($this->requireDecor() === FALSE or $this->requireAction(ACTION_TRAITEMENT) === FALSE) {
			return;
		}

		$eTool = $this->createPhyto(['dose' => 2.0]);
		$eToolOther = $this->createPhyto();

		$treatment = ['dose' => 2.0, 'unit' => 'kg/ha', 'water' => NULL];
		$body = ['action' => $this->getAction(ACTION_TRAITEMENT)['id'], 'products' => [$eTool['id']]] + $this->getCreateBody($this->getCultivation());

		$id = $this->createTreatment($body, $treatment);

		if($id === NULL) {
			return;
		}

		// Une erreur de type interrompt la route avant toute réponse : elle se rend ici comme un échec du cas.
		$call = function(string $method, array $bodyCall) use($id): array {

			try {
				$response = $this->callApi($method, $method === 'POST' ? 'task' : 'task/{id}', body: $bodyCall, get: $method === 'POST' ? [] : ['id' => $id]);
			} catch(\TypeError $e) {
				return ['TypeError '.$e->getMessage()];
			}

			return [$response['status'], array_column(is_array($response['body']) ? $response['body'] : [], 'code')];

		};

		$read = fn() => Task::model()->select('products', 'treatment')->whereId($id)->get()->extracts(['products', 'treatment']);
		$countTool = fn() => \work\Tool::model()->whereStructure($this->eStructure)->count();
		$countTask = fn() => Task::model()->whereCultivation($body['cultivation'])->count();

		$taskBefore = $read();
		$toolBefore = $countTool();
		$taskCountBefore = $countTask();

		$refused = [400, ['Tool::name.check', 'Task::treatment.newProduct']];

		$this->assertEquals($refused, $call('PUT', ['properties' => ['products'], 'products' => ['new']]), 'sans productNew, la référence');

		// `productNew` et `productQuery` sont des clés de l'écran, que l'API refuse comme inconnues quelle que
		// soit leur forme, avant que l'intervention ne les lise
		$unknown = [400, ['property_unknown']];

		foreach(['une chaîne' => 'x', 'un entier' => 5, 'un booléen' => TRUE, 'une liste' => ['x']] as $label => $productNew) {
			$this->assertEquals($unknown, $call('PUT', ['properties' => ['products'], 'products' => ['new'], 'productNew' => $productNew]), 'productNew en '.$label);
		}

		$this->assertEquals($unknown, $call('PUT', ['properties' => ['products'], 'products' => ['new'], 'productNew' => ['name' => ['x']]]), 'un nom en tableau');
		$this->assertEquals($unknown, $call('PUT', ['properties' => ['products', 'treatment'], 'products' => ['new'], 'productNew' => 'x', 'treatment' => ['dose' => 3.0, 'unit' => 'L/ha']]), 'avec la dose');
		$this->assertEquals($unknown, $call('POST', ['products' => ['new'], 'productNew' => 'x', 'treatment' => $treatment] + $body), 'à la création');

		$this->assertEquals($taskBefore, $read(), 'l\'intervention est inchangée');
		$this->assertEquals($toolBefore, $countTool(), 'aucun produit créé');
		$this->assertEquals($taskCountBefore, $countTask(), 'aucune intervention créée');

		$this->assertEquals($unknown, $call('PUT', ['properties' => ['products'], 'products' => [$eToolOther['id']], 'productQuery' => 'cvbc']), 'productQuery en chaîne');
		$this->assertEquals($unknown, $call('PUT', ['properties' => ['products'], 'products' => [$eToolOther['id']], 'productQuery' => ['cvbc']]), 'productQuery en liste');

	}

	/**
	 * Une clé `water` absente de `treatment` garde la bouillie, quelle que soit la route, et seule l'absence
	 * la garde : `null` et une chaîne vide l'effacent, comme quitter le traitement.
	 */
	public function testTreatmentWaterKept(): void {

		if($this->requireDecor() === FALSE or $this->requireAction(ACTION_TRAITEMENT) === FALSE) {
			return;
		}

		$actionId = $this->getAction(ACTION_TRAITEMENT)['id'];
		$body = ['action' => $actionId] + $this->getCreateBody($this->getCultivation());
		$treatment = ['dose' => 2.0, 'unit' => 'kg/ha', 'water' => 300, 'part' => 30];

		$id = $this->createTreatment($body, $treatment);

		if($id === NULL) {
			return;
		}

		$water = fn() => Task::model()->select('treatment')->whereId($id)->get()['treatment']['water'] ?? NULL;

		$put = function(array $bodyUpdate) use($id, $water, $treatment): ?int {

			// Sans build(), qui validerait ce traitement déjà valide : chaque essai repart du même, et l'écrire par la
			// route ferait dépendre le décor de ce que la route garde.
			Task::model()->whereId($id)->update(['treatment' => $treatment]);

			$response = $this->callApi('PUT', 'task/{id}', body: $bodyUpdate, get: ['id' => $id]);
			$this->assertEquals(200, $response['status'], json_encode($bodyUpdate));

			return $water();

		};

		$dose = ['dose' => 3.0, 'unit' => 'kg/ha'];

		$this->assertEquals(300, $put(['properties' => ['treatment'], 'treatment' => $dose]), 'la dose seule');
		$this->assertEquals(300, $put(['properties' => ['action', 'treatment'], 'action' => $actionId, 'treatment' => $dose]), 'avec l\'action reposée');
		$this->assertEquals(300, $put(['treatment' => $dose] + $body), 'en modification complète');
		$this->assertEquals(300, $put(['properties' => ['treatment'], 'treatment' => ['part' => 50]]), 'la part seule');

		$this->assertEquals(200, $put(['properties' => ['treatment'], 'treatment' => ['water' => 200] + $dose]), 'une bouillie envoyée');
		$this->assertEquals(NULL, $put(['properties' => ['treatment'], 'treatment' => ['water' => NULL] + $dose]), 'une bouillie nulle');
		$this->assertEquals(NULL, $put(['properties' => ['treatment'], 'treatment' => ['water' => ''] + $dose]), 'une bouillie vide');

		$this->assertEquals(NULL, $put(['properties' => ['action'], 'action' => $this->getAction(ACTION_PLANTATION)['id']]), 'en quittant le traitement');

		// Rien à garder sur une intervention qui n'a pas encore de traitement. Sans build(), qui viderait le traitement
		// sur l'action que la route vient de poser : le décor veut l'action de traitement sans traitement.
		Task::model()->whereId($id)->update(['action' => $actionId, 'treatment' => NULL]);

		$warnings = $this->getWarnings(function() use($id, $dose) {

			$response = $this->callApi('PUT', 'task/{id}', body: ['properties' => ['treatment'], 'treatment' => $dose], get: ['id' => $id]);
			$this->assertEquals(200, $response['status'], 'un premier traitement');

		});

		$this->assertEquals([], $warnings, 'un premier traitement, aucun avertissement');
		$this->assertEquals(NULL, $water(), 'un premier traitement sans bouillie');

	}

	/**
	 * Une dose envoyée sans clé `unit` garde l'unité du traitement ; une unité envoyée vide avec une dose est
	 * refusée, une dose sans unité ne se lisant pas.
	 */
	public function testTreatmentUnit(): void {

		if($this->requireDecor() === FALSE or $this->requireAction(ACTION_TRAITEMENT) === FALSE) {
			return;
		}

		$response = $this->callApi('POST', 'task', body: [
			'action' => $this->getAction(ACTION_TRAITEMENT)['id'],
			'treatment' => ['dose' => 2.0, 'unit' => 'L/ha', 'water' => NULL],
		] + $this->getCreateBody($this->getCultivation()));

		if($this->assertEquals(201, $response['status'], 'le traitement est refusé') === FALSE) {
			return;
		}

		$id = $response['body']['id'];

		$response = $this->callApi('PUT', 'task/{id}', body: [
			'properties' => ['treatment'],
			'treatment' => ['dose' => 3.0],
		], get: ['id' => $id]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals([3.0, 'L/ha'], [$response['body']['treatment']['dose'] ?? NULL, $response['body']['treatment']['unit'] ?? NULL], 'la dose change, l\'unité reste');

		$response = $this->callApi('PUT', 'task/{id}', body: [
			'properties' => ['treatment'],
			'treatment' => ['dose' => 4.0, 'unit' => ''],
		], get: ['id' => $id]);

		$this->assertEquals(400, $response['status'], 'une dose sans unité est refusée');
		$this->assertEquals('Task::treatment.unit', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Une clé `dose` absente de `treatment` garde la dose et son unité, et seule l'absence la garde.
	 */
	public function testTreatmentDoseKept(): void {

		if($this->requireDecor() === FALSE or $this->requireAction(ACTION_TRAITEMENT) === FALSE) {
			return;
		}

		$treatment = ['dose' => 2.0, 'unit' => 'kg/ha', 'water' => 300, 'part' => 30];

		$id = $this->createTreatment(['action' => $this->getAction(ACTION_TRAITEMENT)['id']] + $this->getCreateBody($this->getCultivation()), $treatment);

		if($id === NULL) {
			return;
		}

		$put = function(array $treatmentUpdate) use($id, $treatment): array {

			// Sans build(), qui validerait ce traitement déjà valide : chaque essai repart du même, et l'écrire par la
			// route ferait dépendre le décor de ce que la route garde.
			Task::model()->whereId($id)->update(['treatment' => $treatment]);

			$response = $this->callApi('PUT', 'task/{id}', body: ['properties' => ['treatment'], 'treatment' => $treatmentUpdate], get: ['id' => $id]);
			$this->assertEquals(200, $response['status'], json_encode($treatmentUpdate));

			$treatmentRead = Task::model()->select('treatment')->whereId($id)->get()['treatment'];

			return [$treatmentRead['dose'], $treatmentRead['unit']];

		};

		$this->assertEquals([2.0, 'kg/ha'], $put(['water' => 200]), 'la bouillie seule');
		$this->assertEquals([2.0, 'kg/ha'], $put(['part' => 50]), 'la part seule');
		$this->assertEquals([2.0, 'kg/ha'], $put([]), 'un traitement sans clé');

		$response = $this->callApi('PUT', 'task/{id}', body: ['properties' => ['products', 'treatment'], 'products' => [], 'treatment' => ['part' => 50]], get: ['id' => $id]);
		$this->assertEquals(200, $response['status']);
		$this->assertEquals(2.0, Task::model()->select('treatment')->whereId($id)->get()['treatment']['dose'], 'les mêmes produits nommés');

		$this->assertEquals([NULL, NULL], $put(['dose' => NULL, 'water' => 300]), 'une dose nulle');
		$this->assertEquals([NULL, NULL], $put(['dose' => '', 'water' => 300]), 'une dose vide');

	}

	/** Un corps vide se refuse en 400 et nomme ce qui manque, plutôt que de lever en 500. */
	public function testCreateRequiresStatusAndCategory(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$empty = $this->callApi('POST', 'task', body: []);
		$withoutCategory = $this->callApi('POST', 'task', body: ['status' => Task::TODO]);
		$unknownStatus = $this->callApi('POST', 'task', body: ['status' => 'sonde', 'category' => $this->getCategoryCulture()['id']]);

		$this->assertEquals(400, $empty['status']);
		$this->assertEquals('missing_status', $empty['body'][0]['code'] ?? NULL);
		$this->assertEquals('missing_category', $withoutCategory['body'][0]['code'] ?? NULL);
		$this->assertEquals('unknown_status', $unknownStatus['body'][0]['code'] ?? NULL);

	}

	/** Les références du corps sont bornées par la structure, et la mise en culture par la série. */
	public function testCreateIsScopedToStructure(): void {

		if($this->requireDecor() === FALSE or $this->requireStructureForeign() === FALSE) {
			return;
		}

		// Insertion directe, comme createTaskForeign() : createSeries() pose la structure du décor, et le
		// cas veut une série d'une autre structure, dont build() n'aurait aucune valeur à refuser.
		$eSeriesForeign = new Series([
			'structure' => $this->getStructureForeign(),
			'name' => 'Série étrangère',
			'cycle' => Series::ANNUAL,
			'use' => Series::BLOCK,
			'mode' => Series::OPEN_FIELD,
			'season' => $this->getSeason(),
			'plants' => 0
		]);

		Series::model()->insert($eSeriesForeign);

		$body = $this->getCreateBody($this->getCultivation());

		$foreignSeries = $this->callApi('POST', 'task', body: ['series' => $eSeriesForeign['id']] + $body);
		$foreignCultivation = $this->callApi('POST', 'task', body: ['cultivation' => $this->createCultivation($this->createSeries('Autre série'))['id']] + $body);

		$this->assertEquals(404, $foreignSeries['status']);
		$this->assertEquals('unknown_series', $foreignSeries['body'][0]['code'] ?? NULL);
		$this->assertEquals('unknown_cultivation', $foreignCultivation['body'][0]['code'] ?? NULL);

	}

	/** Comme à l'écran, un travail de culture sur une série d'une seule espèce porte sa mise en culture. */
	public function testCreateRequiresCultivationOnSingleSpeciesSeries(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eSeries = $this->createSeries('Série d\'une espèce');
		$eCultivation = $this->createCultivation($eSeries);

		// createSeries() pose déjà une espèce que CultivationLib::create() ajoute une seconde fois : le
		// compte se remet à ce que la série porte vraiment, une seule mise en culture.
		Series::model()->update($eSeries, ['plants' => 1]);

		$response = $this->callApi('POST', 'task', body: ['cultivation' => NULL] + $this->getCreateBody($eCultivation));

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Task::cultivation.check', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Une récolte d'espèce seule, sans série, prend un calibre de son espèce (DB) : l'espèce se construit avant
	 * le calibre (`TaskLib::getPropertiesCreate()`). Le calibre d'une autre espèce reste refusé, et une espèce d'une
	 * autre structure se refuse seule, avec son calibre.
	 */
	public function testCreateHarvestPlantWithSize(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$ePlant = $this->createPlant();
		$eSize = $this->createSize($ePlant);
		$eSizeOther = $this->createSize($this->createPlant());

		$body = fn(\plant\Size $eSize) => [
			'series' => NULL,
			'cultivation' => NULL,
			'plant' => $ePlant['id'],
			'action' => $this->getAction(ACTION_RECOLTE)['id'],
			'description' => NULL,
			'harvestSize' => $eSize['id'],
		] + $this->getCreateBody($this->getCultivation());

		$response = $this->callApi('POST', 'task', body: $body($eSize));

		$this->assertEquals(201, $response['status'], 'la récolte d\'une espèce seule avec son calibre est refusée');
		$this->assertEquals([$ePlant['id'], $eSize['id']], [$response['body']['plant'] ?? NULL, $response['body']['harvestSize'] ?? NULL], 'la récolte ne porte pas son espèce et son calibre');

		$response = $this->callApi('POST', 'task', body: $body($eSizeOther));

		$this->assertEquals(400, $response['status'], 'le calibre d\'une autre espèce n\'est pas refusé');
		$this->assertEquals(['Task::harvestSize.action'], array_column($response['body'], 'code'), 'le refus du calibre d\'une autre espèce');

		// Une espèce d'une autre structure et son calibre : seule l'espèce se refuse, le calibre n'ajoute rien.
		$ePlantForeign = $this->createPlantForeign();

		$eSizeForeign = new \plant\Size([
			'name' => 'Calibre témoin '.uniqid(),
			'plant' => $ePlantForeign,
			'structure' => $this->getStructureForeign(),
			'comment' => NULL,
			'yield' => TRUE,
		]);

		// Sans build() : un calibre d'une autre structure, que le formulaire des calibres de cette structure ne
		// peut pas poser.
		\plant\SizeLib::create($eSizeForeign);

		$response = $this->callApi('POST', 'task', body: ['plant' => $ePlantForeign['id']] + $body($eSizeForeign));

		$this->assertEquals(400, $response['status'], 'l\'espèce d\'une autre structure et son calibre ne sont pas refusés');
		$this->assertEquals(['Task::plant.owned'], array_column($response['body'], 'code'), 'le refus d\'une espèce d\'une autre structure');
		$this->assertEquals(0, Task::model()->wherePlant($ePlantForeign)->count(), 'la récolte refusée a créé une intervention');

	}

	/** Une méthode de l'action, créée par le chemin de l'écran. */
	private function createMethod(\work\Action $eAction): \work\Method {

		$fw = new \FailWatch();

		$eMethod = new \work\Method(['structure' => $this->eStructure]);
		$eMethod->build(\work\MethodLib::getPropertiesCreate(), ['name' => 'Méthode '.uniqid(), 'action' => $eAction['id']]);

		$fw->validate();

		\work\MethodLib::create($eMethod);

		return $eMethod;

	}

	/**
	 * Le compte d'API n'est membre d'aucune structure : une méthode de l'action reste sur l'intervention
	 * par chaque route qui construit `methods`, et la route qui ne les nomme pas n'y touche pas.
	 */
	public function testMethodsKept(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eMethod = $this->createMethod($this->getAction(ACTION_PLANTATION));
		$body = ['methods' => [$eMethod['id']]] + $this->getCreateBody($this->getCultivation());

		$response = $this->callApi('POST', 'task', body: $body);

		if($this->assertEquals(201, $response['status'], 'la création') === FALSE) {
			return;
		}

		$id = $response['body']['id'];
		$methods = fn() => Task::model()->select('methods')->whereId($id)->get()['methods'];

		$this->assertEquals([$eMethod['id']], $methods(), 'à la création');

		$response = $this->callApi('PUT', 'task/{id}', body: $body, get: ['id' => $id]);
		$this->assertEquals(200, $response['status']);
		$this->assertEquals([$eMethod['id']], $methods(), 'en modification complète');

		$response = $this->callApi('PUT', 'task/{id}', body: ['properties' => ['methods'], 'methods' => [$eMethod['id']]], get: ['id' => $id]);
		$this->assertEquals(200, $response['status']);
		$this->assertEquals([$eMethod['id']], $methods(), 'en les nommant');

		$response = $this->callApi('PUT', 'task/{id}', body: ['properties' => ['description'], 'description' => 'Modifiée par l\'API'], get: ['id' => $id]);
		$this->assertEquals(200, $response['status']);
		$this->assertEquals([$eMethod['id']], $methods(), 'sans les nommer');

	}

	/** Ce que l'étape écarte sans le droit de l'utilisateur : une autre action, un id inconnu, une autre structure. */
	public function testMethodsFiltered(): void {

		if($this->requireDecor() === FALSE or $this->requireStructureForeign() === FALSE) {
			return;
		}

		$eAction = $this->getAction(ACTION_PLANTATION);

		$eMethod = $this->createMethod($eAction);
		$eMethodOtherAction = $this->createMethod($this->getAction(ACTION_RECOLTE));

		// Un témoin que build() refuserait : il porte l'action du décor sous une autre structure, pour que
		// seul le filtre sur la structure l'écarte, celui sur l'action le laissant passer.
		$eMethodForeign = new \work\Method([
			'structure' => $this->getStructureForeign(),
			'action' => $eAction,
			'name' => 'Méthode '.uniqid(),
		]);
		\work\Method::model()->insert($eMethodForeign);

		$response = $this->callApi('POST', 'task', body: [
			'methods' => [$eMethod['id'], $eMethodOtherAction['id'], $eMethodForeign['id'], PHP_INT_MAX],
		] + $this->getCreateBody($this->getCultivation()));

		if($this->assertEquals(201, $response['status'], 'la création') === FALSE) {
			return;
		}

		$this->assertEquals([$eMethod['id']], Task::model()->select('methods')->whereId($response['body']['id'])->get()['methods']);

	}

	/**
	 * Un second produit du catalogue créé dans le même processus n'est pas dans le cache que la première
	 * création a chargé : la lecture du produit ne doit pas l'y chercher.
	 */
	public function testSecondProductFromCatalog(): void {

		if($this->requireDecor() === FALSE or $this->requireAction(ACTION_TRAITEMENT) === FALSE) {
			return;
		}

		$amms = $this->getAmmsFree(2);

		if($this->assertDecorPresent(count($amms) === 2, 'le catalogue porte deux produits que la structure n\'a pas') === FALSE) {
			return;
		}

		$body = [
			'action' => $this->getAction(ACTION_TRAITEMENT)['id'],
			'treatment' => ['dose' => 2.0, 'unit' => 'kg/ha', 'water' => NULL],
		] + $this->getCreateBody($this->getCultivation());

		$warnings = $this->getWarnings(function() use($amms, $body, &$response) {

			foreach($amms as $amm) {

				$response = $this->callApi('POST', 'task', body: ['products' => ['amm-'.$amm]] + $body);
				$this->assertEquals(201, $response['status'], 'la création avec '.$amm);

			}

		});

		$this->assertEquals([], $warnings, 'aucun avertissement');

		$eTool = \work\ToolLib::getPhytoByAmm($this->eStructure, $amms[1]);

		$this->assertEquals([$eTool['id']], Task::model()->select('products')->whereId($response['body']['id'])->get()['products'], 'le second produit est posé');

	}

	/** La dernière ligne de l'historique de l'intervention, avec son événement et son auteur. */
	private function getHistoryLast(Task $eTask): History {

		return History::model()
			->select(['event', 'user'])
			->whereTask($eTask)
			->sort(['id' => SORT_DESC])
			->get();

	}

	/** Une intervention à faire est faite au jour envoyé, et l'historique d'un geste par clé est signé du compte d'API. */
	public function testDone(): void {

		if($this->requireDecor() === FALSE or $this->requireUserApi() === FALSE) {
			return;
		}

		$eTask = $this->createTask();
		$date = toDate(\Clock::timestamp() - 86400 * 7);

		$response = $this->callApi('PATCH', 'task/{id}/done', body: ['done' => ['date' => $date]], get: ['id' => $eTask['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(Task::DONE, $response['body']['status'] ?? NULL);
		$this->assertEquals($date, $response['body']['doneDate'] ?? NULL);
		$this->assertEquals(toWeek($date), $response['body']['doneWeek'] ?? NULL);

		$eHistory = $this->getHistoryLast($eTask);

		$this->assertEquals(History::DONE, $eHistory['event'] ?? NULL, 'l\'historique dit le geste');
		$this->assertTrue($eHistory['user']->is($this->getUserApi()), 'l\'historique est signé du compte d\'API, et non de l\'administrateur qui a créé la clé');

	}

	/** Le même geste par une application tierce, que l'administrateur a autorisée par OAuth, est signé de lui. */
	public function testDoneByThirdParty(): void {

		if($this->requireDecor() === FALSE or $this->requireUserApi() === FALSE) {
			return;
		}

		$eTask = $this->createTask();

		$response = $this->callAsThirdParty('PATCH', 'task/{id}/done', body: ['done' => ['date' => \Clock::date()]], get: ['id' => $eTask['id']]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));

		$eHistory = $this->getHistoryLast($eTask);

		$this->assertEquals(History::DONE, $eHistory['event'] ?? NULL, 'l\'historique dit le geste');
		$this->assertTrue($eHistory['user']->is($this->getAdmin()), 'l\'historique est signé de la personne du jeton, et non du compte d\'API');

	}

	/** À la semaine seule, l'intervention est faite cette semaine-là, sans jour quand ce n'est pas la semaine en cours. */
	public function testDoneWeek(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eTask = $this->createTask();
		$week = toWeek(toDate(\Clock::timestamp() - 86400 * 14));

		$response = $this->callApi('PATCH', 'task/{id}/done', body: ['done' => ['week' => $week]], get: ['id' => $eTask['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(Task::DONE, $response['body']['status'] ?? NULL);
		$this->assertEquals($week, $response['body']['doneWeek'] ?? NULL);
		$this->assertTrue(array_key_exists('doneDate', $response['body']) and $response['body']['doneDate'] === NULL, 'aucun jour n\'est deviné hors de la semaine en cours');

	}

	/** Les refus de la coche : l'état, le corps, le jour à venir, le jour du traitement, l'autre structure. */
	public function testDoneRefusals(): void {

		if(
			$this->requireDecor() === FALSE or
			$this->requireAction(ACTION_TRAITEMENT) === FALSE or
			$this->requireStructureForeign() === FALSE
		) {
			return;
		}

		$date = toDate(\Clock::timestamp() - 86400 * 7);
		$refusals = [];

		$eTaskDone = $this->createTask(status: Task::DONE);
		$refusals['déjà faite'] = [400, 'Task::status.done', $eTaskDone, ['done' => ['date' => $date]]];

		$eTask = $this->createTask();
		$refusals['sans done'] = [400, 'Task::done.check', $eTask, []];
		$refusals['done en chaîne'] = [400, 'Task::done.check', $eTask, ['done' => $date]];
		$refusals['date mal formée'] = [400, 'Task::done.check', $eTask, ['done' => ['date' => '2026-02-30']]];
		$refusals['jour à venir'] = [400, 'Task::done.future', $eTask, ['done' => ['date' => toDate(\Clock::timestamp() + 86400 * 2)]]];

		$body = ['action' => $this->getAction(ACTION_TRAITEMENT)['id'], 'products' => [$this->createPhyto()['id']]] + $this->getCreateBody($this->getCultivation());
		$create = $this->callApi('POST', 'task', body: $body);

		$this->assertEquals(201, $create['status'], 'le traitement avec produit est créé');

		$eTaskTreatment = new Task(['id' => $create['body']['id'] ?? NULL]);
		$refusals['traitement à la semaine'] = [400, 'Task::done.treatmentDay', $eTaskTreatment, ['done' => ['week' => toWeek($date)]]];

		$refusals['autre structure'] = [404, 'not_found', $this->createTaskForeign(), ['done' => ['date' => $date]]];

		foreach($refusals as $label => [$status, $code, $eTaskRefused, $bodyRefused]) {

			$response = $this->callApi('PATCH', 'task/{id}/done', body: $bodyRefused, get: ['id' => $eTaskRefused['id']]);

			$this->assertEquals($status, $response['status'], $label.', statut');
			$this->assertEquals($code, $response['body'][0]['code'] ?? NULL, $label.', code');

		}

		$this->assertEquals(Task::TODO, Task::model()->select('status')->whereId($eTask)->get()['status'], 'l\'intervention refusée reste à faire');

		$response = $this->callApi('PATCH', 'task/{id}/done', body: ['done' => ['date' => $date]], get: ['id' => $eTaskTreatment['id']]);

		$this->assertEquals(200, $response['status'], 'le traitement se fait au jour');

	}

	/** Une intervention faite redevient à faire, sans semaine ni jour faits, et l'historique d'un geste par clé est signé du compte d'API. */
	public function testTodo(): void {

		if($this->requireDecor() === FALSE or $this->requireUserApi() === FALSE) {
			return;
		}

		$eTask = $this->createTask(status: Task::DONE);

		$response = $this->callApi('PATCH', 'task/{id}/todo', get: ['id' => $eTask['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(Task::TODO, $response['body']['status'] ?? NULL);
		$this->assertTrue(array_key_exists('doneWeek', $response['body']) and $response['body']['doneWeek'] === NULL, 'la semaine faite est effacée');
		$this->assertTrue(array_key_exists('doneDate', $response['body']) and $response['body']['doneDate'] === NULL, 'le jour fait est effacé');

		$eHistory = $this->getHistoryLast($eTask);

		$this->assertEquals(History::TODO, $eHistory['event'] ?? NULL, 'l\'historique dit le geste');
		$this->assertTrue($eHistory['user']->is($this->getUserApi()), 'l\'historique est signé du compte d\'API, et non de l\'administrateur qui a créé la clé');

	}

	/** Une intervention à faire n'est pas remise à faire, et celle d'une autre structure n'est pas trouvée. */
	public function testTodoRefusals(): void {

		if($this->requireDecor() === FALSE or $this->requireStructureForeign() === FALSE) {
			return;
		}

		$response = $this->callApi('PATCH', 'task/{id}/todo', get: ['id' => $this->createTask()['id']]);

		$this->assertEquals(400, $response['status'], 'à faire, statut');
		$this->assertEquals('Task::status.todo', $response['body'][0]['code'] ?? NULL, 'à faire, code');

		$eTaskForeign = $this->createTaskForeign();
		// Sans build() ni Lib : le témoin d'une autre structure est posé fait tel quel, son historique et sa série
		// n'étant pas ce que le cas éprouve.
		Task::model()->update($eTaskForeign, ['status' => Task::DONE, 'doneWeek' => \Clock::week()]);

		$response = $this->callApi('PATCH', 'task/{id}/todo', get: ['id' => $eTaskForeign['id']]);

		$this->assertEquals(404, $response['status'], 'autre structure, statut');
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL, 'autre structure, code');
		$this->assertEquals(Task::DONE, Task::model()->select('status')->whereId($eTaskForeign)->get()['status'], 'l\'intervention de l\'autre structure reste faite');

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'task/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

}
?>
