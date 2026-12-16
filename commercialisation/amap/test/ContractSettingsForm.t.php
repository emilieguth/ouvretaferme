<?php
namespace amap;

/**
 * Les réglages exercés par les noms que l'écran rend lui-même : qui pose une absence et le délai
 * d'annonce, sur l'onglet Paramétrage côté ferme, puis les échéances et les moyens acceptés du
 * contrat, sur son onglet Réglages. Puis les réglages que l'onglet ne propose pas, et qu'un POST forgé
 * ne doit pas écrire.
 *
 * ⚠️ **Ce qu'aucun autre contrôle du package ne peut voir.** `Contract.t.php` pèse déjà les
 * propriétés en tableau, mais il passe la valeur à `build()`, donc déjà sous forme de tableau. Or le nom
 * du champ vit dans le formulaire et ne se consomme que dans le POST : un groupe nommé
 * `paymentMethods` au lieu de `paymentMethods[]` laisse `build()` parfaitement content, et ne lui fait
 * pourtant arriver **qu'une seule valeur**. `parse_str()` ne garde que la dernière occurrence d'un nom
 * répété sans crochets, et le cast `array` en refait un tableau d'un élément (`Module::cast()`,
 * `settype()`) : rien ne lève, rien ne s'affiche, et le contrat n'enregistre qu'un seul des moyens
 * cochés. Un contrôle qui
 * compose lui-même son entrée ne peut structurellement pas l'attraper.
 *
 * Ces contrôles ne composent donc pas le nom : ils lisent les `name` que le formulaire a rendus,
 * assemblent la requête comme un navigateur le ferait pour les cases cochées, et la passent à la
 * route. Les champs voisins du même bloc sont reposés à leur valeur courante, comme le navigateur
 * les reposte.
 *
 * Qui pose une absence (`absenceBy`) suit le même chemin, par les attributs que ses interrupteurs postent.
 *
 * Les échéances et les moyens acceptés font l'aller et le retour, parce que l'aller seul a déjà
 * laissé passer un défaut : la colonne portait les bonnes valeurs et l'écran n'en recochait aucune.
 * Ce qui se vérifie après l'enregistrement est donc l'écran relu, et non la base.
 *
 * Décor : `DistributionFixtureTest`, plus le rattachement et le contrat que chaque méthode pose dans
 * sa propre transaction.
 *
 * Lancement : dev/test package=amap file=ContractSettingsForm
 */
class ContractSettingsFormTest extends DistributionFixtureTest {

	/**
	 * Qui pose une absence, par les deux interrupteurs de l'onglet Paramétrage : chacun poste le seul
	 * membre qu'il porte (`by`) et la valeur qu'il donnerait (`value`), lus sur l'onglet rendu et non
	 * composés ici, et la ligne garde l'autre membre. Aucun membre est une réponse, « le producteur
	 * seul ».
	 *
	 * Un nom inconnu se refuse avant le calcul, à l'ajout comme au retrait : retirer un membre que
	 * l'ensemble ne porte pas le laisserait intact, et la route dirait l'avoir enregistré. Une ligne qui
	 * porte encore le bit retiré du producteur (4) se recompose sur les deux membres du schéma, au lieu
	 * d'être refusée à chaque geste par le cast. Seule la ferme qui livre écrit, et tant qu'elle livre.
	 */
	public function testAbsenceSwitchesOneMember(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer] = $this->scene();

		$read = fn(): int => Producer::model()->select('absenceBy')->whereId($eProducer['id'])->get()['absenceBy']->get();

		// Écrit hors de `build()` : le cas part de l'ensemble vide, quelle que soit la valeur du décor.
		Producer::model()->update($eProducer, ['absenceBy' => new \Set(0)]);

		$switches = $this->absenceSwitches($this->tab($eProducer));

		$this->assertEquals(['customer', 'referent'], array_keys($switches), 'l\'onglet ne rend pas un interrupteur pour l\'adhérent puis un pour le référent');
		$this->assertEquals(['1', '1'], array_column($switches, 'value'), 'un interrupteur éteint ne poste pas l\'allumage');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/producer:doUpdateAbsence', $switches['customer']), 'la route refuse d\'allumer l\'adhérent');
		$this->assertEquals(Producer::CUSTOMER, $read(), 'l\'adhérent allumé n\'est pas enregistré');

		$switches = $this->absenceSwitches($this->tab($eProducer));

		$this->assertEquals('0', $switches['customer']['value'], 'l\'onglet relu ne rend pas l\'adhérent allumé');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/producer:doUpdateAbsence', $switches['referent']), 'la route refuse d\'allumer le référent');
		$this->assertEquals(Producer::CUSTOMER | Producer::REFERENT, $read(), 'allumer le référent éteint l\'adhérent');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/producer:doUpdateAbsence', $switches['customer']), 'la route refuse d\'éteindre l\'adhérent');
		$this->assertEquals(Producer::REFERENT, $read(), 'éteindre l\'adhérent ne garde pas le référent');

		foreach(['producer' => '1', '4' => '0', '3' => '1', '' => '1'] as $by => $value) {

			[$class, $fail] = $this->executePage('amap/producer:doUpdateAbsence', ['id' => $eProducer['id'], 'by' => (string)$by, 'value' => $value]);

			$this->assertEquals(\FailAction::class, $class, 'le nom « '.$by.' » est accepté avec la valeur '.$value);
			$this->assertTrue(str_contains((string)$fail, 'absenceBy.check'), 'le refus du nom « '.$by.' » ne nomme pas le champ, rendu '.$fail);
			$this->assertEquals(Producer::REFERENT, $read(), 'le nom « '.$by.' » refusé a écrit');

		}

		// Écrit hors de `build()`, qui refuse le bit 4 : c'est la ligne d'avant la reprise qu'on éprouve.
		Producer::model()->update($eProducer, ['absenceBy' => new \Set(4 | Producer::REFERENT)]);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/producer:doUpdateAbsence', ['id' => $eProducer['id'], 'by' => 'customer', 'value' => '1']), 'une ligne qui porte le bit retiré refuse le geste');
		$this->assertEquals(Producer::CUSTOMER | Producer::REFERENT, $read(), 'le bit retiré n\'est pas écarté, ou le référent est perdu');

		// Le second de deux clics qui se recouvrent : la route a lu la ligne avant que le premier écrive.
		// L'autre membre se relit sous verrou, et non sur cette lecture périmée.
		Producer::model()->update($eProducer, ['absenceBy' => new \Set(Producer::REFERENT)]);

		$eProducerStale = new Producer(['id' => $eProducer['id'], 'absenceBy' => new \Set(0)]);

		ProducerLib::updateAbsence($eProducerStale, 'customer', TRUE);

		$this->assertEquals(Producer::CUSTOMER | Producer::REFERENT, $read(), 'une lecture périmée efface le référent posé entre-temps');

		$this->connect(self::USER);
		$this->assertEquals([\NotAllowedAction::class, 'canUpdateDelivery'], $this->executePage('amap/producer:doUpdateAbsence', ['id' => $eProducer['id'], 'by' => 'customer', 'value' => '0']), 'le bureau écrit la règle du producteur');
		$this->connect($this->userProducer);

		// Écrit hors de `build()` : le retrait passe par `archive()`, qui écrit bien plus que le statut lu ici.
		Producer::model()->update($eProducer, ['status' => Producer::ARCHIVED]);

		// Le geste d'une page restée ouverte : la route laisse passer, et le statut relu sous verrou rend
		// l'alerte, la transaction refermée.
		$states = \ModuleModel::getTransactionStates();

		$this->assertEquals([\FailAction::class, 'Producer::absenceBy.archived'], $this->executePage('amap/producer:doUpdateAbsence', ['id' => $eProducer['id'], 'by' => 'customer', 'value' => '0']), 'un rattachement retiré, posté d\'une page restée ouverte, ne rend pas l\'alerte');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus de la route laisse une transaction ouverte');
		$this->assertEquals(Producer::CUSTOMER | Producer::REFERENT, $read(), 'le rattachement retiré a écrit');

		// Le retrait passé entre la garde de la route et l'écriture : l'élément lu dit encore actif.
		$eProducerStale = new Producer(['id' => $eProducer['id'], 'absenceBy' => new \Set(Producer::CUSTOMER | Producer::REFERENT), 'status' => Producer::ACTIVE]);

		$fw = new \FailWatch();

		ProducerLib::updateAbsence($eProducerStale, 'customer', FALSE);

		$this->assertTrue($fw->has('Producer::absenceBy.archived'), 'un retrait passé entre la garde et l\'écriture n\'est pas refusé');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus du Lib laisse une transaction ouverte');
		$this->assertEquals(Producer::CUSTOMER | Producer::REFERENT, $read(), 'un retrait passé entre la garde et l\'écriture laisse écrire');

	}

	/**
	 * Le délai d'annonce, saisi sur place dans le formulaire que l'onglet rend : un nombre négatif est
	 * refusé sur son champ, un nombre s'écrit, le champ vide revient à « dès qu'il est écrit ». La route
	 * ne construit plus que lui : qui pose une absence, posté avec, reste tel quel.
	 */
	public function testContentAnnouncedInline(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer] = $this->scene();

		$read = fn(): Producer => Producer::model()->select('absenceBy', 'contentAnnouncedDays')->whereId($eProducer['id'])->get();

		// Écrit hors de `build()` : le cas part d'une valeur connue, quelle que soit celle du décor.
		Producer::model()->update($eProducer, ['absenceBy' => new \Set(Producer::REFERENT), 'contentAnnouncedDays' => NULL]);

		$block = $this->block($this->tab($eProducer), 'amap/producer:doUpdateDelivery');

		$this->assertEquals(1, preg_match('/<input(?=[^>]*type="hidden")(?=[^>]*name="id")[^>]*value="'.$eProducer['id'].'"[^>]*>/', $block), 'le formulaire du délai ne poste pas le rattachement');
		$this->assertEquals(1, preg_match('/<input[^>]*name="contentAnnouncedDays"/', $block), 'le formulaire du délai ne rend pas son champ');

		$post = fn(array $input): array => $this->executePage('amap/producer:doUpdateDelivery', ['id' => $eProducer['id']] + $input);

		[$class, $fail] = $post(['contentAnnouncedDays' => '-2']);

		$this->assertEquals(\FailAction::class, $class, 'un délai négatif est accepté');
		$this->assertTrue(str_contains((string)$fail, 'contentAnnouncedDays.check'), 'le refus du délai négatif ne nomme pas le champ, rendu '.$fail);
		$this->assertEquals(NULL, $read()['contentAnnouncedDays'], 'le délai refusé a écrit');

		[$class, $fail] = $post(['contentAnnouncedDays' => ['3']]);

		$this->assertEquals(\FailAction::class, $class, 'un délai posté en tableau est accepté');
		$this->assertTrue(str_contains((string)$fail, 'contentAnnouncedDays.check'), 'le refus du délai en tableau ne nomme pas le champ, rendu '.$fail);
		$this->assertEquals(NULL, $read()['contentAnnouncedDays'], 'le délai en tableau a écrit');

		$this->assertEquals([\ViewAction::class, NULL], $post(['contentAnnouncedDays' => '3', 'absenceBy' => [Producer::CUSTOMER]]), 'la route refuse un délai de trois jours');
		$this->assertEquals(3, $read()['contentAnnouncedDays'], 'le délai de trois jours n\'est pas enregistré');
		$this->assertEquals(Producer::REFERENT, $read()['absenceBy']->get(), 'la route du délai écrit qui pose une absence');

		$this->assertEquals([\ViewAction::class, NULL], $post(['contentAnnouncedDays' => '']), 'la route refuse le champ vide');
		$this->assertEquals(NULL, $read()['contentAnnouncedDays'], 'le champ vide ne revient pas à « dès qu\'il est écrit »');

	}

	/**
	 * Le délai d'annonce, la copie des souscriptions et la présentation, chacun écrit par qui en a le droit
	 * et tant que le rattachement est actif. Le statut se relit sous verrou dans le Lib : posté d'une page
	 * restée ouverte après un retrait, ou retiré entre la garde de la route et l'écriture, le geste rend
	 * l'alerte de sa propriété et n'écrit rien.
	 */
	public function testSettingsRefusedOnceRetired(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer] = $this->scene();

		$read = fn(): Producer => Producer::model()->select('contentAnnouncedDays', 'emailSubscription', 'description')->whereId($eProducer['id'])->get();

		// Écrit hors de `build()` : le cas part de valeurs connues, quelles que soient celles du décor.
		Producer::model()->update($eProducer, ['contentAnnouncedDays' => NULL, 'emailSubscription' => FALSE, 'description' => NULL]);

		$routes = [
			'doUpdateDelivery' => ['contentAnnouncedDays', ['contentAnnouncedDays' => '3'], ProducerLib::updateContentAnnounced(...)],
			'doUpdateEmail' => ['emailSubscription', ['emailSubscription' => '1'], ProducerLib::updateEmailSubscription(...)],
			'doUpdateDescription' => ['description', ['description' => '<p>Présentation</p>'], ProducerLib::updateDescription(...)]
		];

		// La présentation est au bureau, les règles de retrait et la copie à la structure qui livre.
		$this->connect(self::USER);

		foreach(['doUpdateDelivery' => 'canUpdateDelivery', 'doUpdateEmail' => 'canUpdateEmail'] as $route => $right) {
			$this->assertEquals([\NotAllowedAction::class, $right], $this->executePage('amap/producer:'.$route, ['id' => $eProducer['id']] + $routes[$route][1]), 'le bureau écrit par '.$route.' un réglage de la structure qui livre');
		}

		$this->assertEquals(\ReloadAction::class, $this->executePage('amap/producer:doUpdateDescription', ['id' => $eProducer['id'], 'description' => '<p>Présentation</p>'])[0], 'le bureau n\'écrit pas la présentation');
		$this->assertTrue(str_contains((string)$read()['description'], 'Présentation'), 'la présentation n\'est pas enregistrée');

		Producer::model()->update($eProducer, ['description' => NULL]);

		$this->connect($this->userProducer);

		$this->assertEquals([\NotAllowedAction::class, 'canUpdate'], $this->executePage('amap/producer:doUpdateDescription', ['id' => $eProducer['id']] + $routes['doUpdateDescription'][1]), 'la structure qui livre écrit la présentation que le bureau écrit d\'elle');

		$this->assertEquals([NULL, FALSE, NULL], [$read()['contentAnnouncedDays'], $read()['emailSubscription'], $read()['description']], 'un geste refusé faute de droit a écrit');

		// Écrit hors de `build()` : le retrait passe par `archive()`, qui écrit bien plus que le statut lu ici.
		Producer::model()->update($eProducer, ['status' => Producer::ARCHIVED]);

		foreach($routes as $route => [$property, $input, $update]) {

			$this->connect(($route === 'doUpdateDescription') ? self::USER : $this->userProducer);

			// Le geste d'une page restée ouverte : la route laisse passer, et le statut relu sous verrou rend l'alerte.
			// Le refus referme sa transaction : la pile revient à l'étage du test.
			$states = \ModuleModel::getTransactionStates();

			$this->assertEquals([\FailAction::class, 'Producer::'.$property.'.archived'], $this->executePage('amap/producer:'.$route, ['id' => $eProducer['id']] + $input), 'un rattachement retiré, posté par '.$route.' d\'une page restée ouverte, ne rend pas l\'alerte');
			$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus de '.$route.' ne rend pas la transaction du test au même étage');

			// Le retrait passé entre la garde de la route et l'écriture : l'élément lu dit encore actif.
			$eProducerStale = new Producer(['id' => $eProducer['id'], 'status' => Producer::ACTIVE]);

			$fw = new \FailWatch();

			$states = \ModuleModel::getTransactionStates();

			$update($eProducerStale, $input);

			$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus de '.$property.' par le Lib ne rend pas la transaction du test au même étage');
			$this->assertTrue($fw->has('Producer::'.$property.'.archived'), 'un retrait passé entre la garde et l\'écriture de '.$property.' n\'est pas refusé');

		}

		$this->assertEquals([NULL, FALSE, NULL], [$read()['contentAnnouncedDays'], $read()['emailSubscription'], $read()['description']], 'un rattachement retiré laisse écrire');

	}

	/**
	 * La lecture seule de la même règle, sur l'onglet Réglages côté collectif : une ligne qui porte
	 * encore le bit retiré, avant la reprise, se lit sans lever et comme si le bit n'y était pas.
	 */
	public function testDeliveryAbsenceByReadOnly(): void {

		$render = fn(int $absenceBy) => ProducerUi::getDeliveryInheritedByAmap(new Producer([
			'absenceBy' => new \Set($absenceBy),
			'contentAnnouncedDays' => NULL
		]));

		$this->assertEquals($render(0), $render(4), 'le bit retiré seul ne se lit pas comme rien de coché');
		$this->assertEquals($render(Producer::CUSTOMER), $render(4 | Producer::CUSTOMER), 'le bit retiré avec l\'adhérent ne se lit pas comme l\'adhérent seul');

	}

	/**
	 * Les échéances (B1, É3), par les noms que le champ rend : le `hidden` vide puis une date par
	 * ligne, comme le navigateur les poste. Les dates partent dans le désordre, l'étape `sort` les
	 * range ; l'écran relu les rend dans cet ordre. Puis la liste vidée : il ne reste que le `hidden`,
	 * et la colonne revient à `NULL`, la seule forme du « rien ».
	 *
	 * C'est le `hidden` qui porte ce second geste. Sans lui, une liste vidée ne posterait rien,
	 * `build()` lirait « non posté » et rendrait aussi `NULL` : le contrôle passerait pour la
	 * mauvaise raison. Il vérifie donc d'abord que le champ rend bien ce `hidden` sous le nom des dates.
	 */
	public function testPaymentDatesRoundTrip(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eContract] = $this->scene(season: TRUE);

		$block = $this->block($this->settings($eProducer, $eContract), 'amap/contract:doUpdateSettings');

		[$hidden, $name] = $this->getPaymentDatesNames($block);

		$this->assertTrue($name !== NULL, 'le champ des échéances ne rend aucune date dans son gabarit');
		$this->assertEquals($name, $hidden, 'le hidden vide ne porte pas le nom des dates : une liste vidée ne posterait plus rien');

		if($name === NULL or $hidden === NULL) {
			return;
		}

		$dates = [$this->day(60), $this->day(40), $this->day(90)];

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doUpdateSettings', $this->settingsPosted($eContract) + $this->datesPosted($hidden, $name, $dates)),
			'les échéances posées sur le formulaire ne sont pas acceptées par la route'
		);

		$sorted = $dates;
		sort($sorted);

		$this->assertEquals($sorted, Contract::model()->select('paymentDates')->whereId($eContract['id'])->get()['paymentDates'], 'le contrat ne porte pas les échéances postées, rangées par date');

		$this->assertEquals(
			$sorted,
			$this->getPaymentDatesShown($this->block($this->settings($eProducer, $eContract), 'amap/contract:doUpdateSettings')),
			'l\'écran relu ne rend pas les échéances enregistrées, une par ligne et dans l\'ordre'
		);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doUpdateSettings', $this->settingsPosted($eContract) + $this->datesPosted($hidden, $name, [])),
			'la liste vidée n\'est pas acceptée par la route'
		);

		$this->assertEquals(NULL, Contract::model()->select('paymentDates')->whereId($eContract['id'])->get()['paymentDates'], 'la liste vidée ne revient pas à NULL');

		$this->assertEquals(
			[],
			$this->getPaymentDatesShown($this->block($this->settings($eProducer, $eContract), 'amap/contract:doUpdateSettings')),
			'un contrat sans échéance s\'ouvre avec des lignes de date'
		);

	}

	/**
	 * Un refus du champ revient sous sa clé, et le groupe des dates porte le wrapper qui le rattache
	 * au champ plutôt qu'au bandeau. La date tombe après la dernière distribution du contrat.
	 */
	public function testPaymentDatesFailOnTheField(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eContract] = $this->scene(season: TRUE);

		$block = $this->block($this->settings($eProducer, $eContract), 'amap/contract:doUpdateSettings');

		[$hidden, $name] = $this->getPaymentDatesNames($block);

		if($name === NULL or $hidden === NULL) {
			$this->assertFail('le champ des échéances ne rend pas ses noms');
			return;
		}

		$this->assertEquals(
			[\FailAction::class, 'Contract::paymentDates.afterEnd'],
			$this->executePage('amap/contract:doUpdateSettings', $this->settingsPosted($eContract) + $this->datesPosted($hidden, $name, [$this->day(40), $this->day(150)])),
			'une échéance après la dernière distribution n\'est pas refusée sous sa clé'
		);

		preg_match('/<input(?=[^>]*type="date")[^>]*name="paymentDates\[\]"[^>]*>/', $block, $match, PREG_OFFSET_CAPTURE);

		$start = strrpos(substr($block, 0, $match[0][1]), 'data-wrapper="');
		$start += strlen('data-wrapper="');
		$wrapper = substr($block, $start, strpos($block, '"', $start) - $start);

		$this->assertTrue(in_array('paymentDates', explode(' ', $wrapper), TRUE), 'le groupe des échéances porte le wrapper « '.$wrapper.' » : le refus tomberait dans le bandeau');

	}

	/** Le champ des échéances est rendu sur les deux profils : une commande par date se souscrit et porte un échéancier. */
	public function testPaymentDatesOnBothProfiles(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eContract] = $this->scene();

		$eContractOrder = $this->contract($eProducer, $this->day(30), $this->day(120), Contract::ORDER_BY_DATE);

		foreach([
			[$eContract, TRUE, 'un panier de saison'],
			[$eContractOrder, TRUE, 'un contrat en commande par date']
		] as [$eContractShown, $expected, $label]) {

			$block = $this->block($this->settings($eProducer, $eContractShown), 'amap/contract:doUpdateSettings');

			$this->assertTrue($block !== '', 'les réglages de '.$label.' ne rendent pas leur formulaire');
			$this->assertEquals($expected, str_contains($block, 'name="paymentDates[]"'), 'le champ des échéances '.($expected ? 'manque sur ' : 'est rendu sur ').$label);

		}

	}

	/**
	 * Une commande par date garde ses réglages de paiement et n'a pas de réglages d'absence, qu'aucun
	 * écran de ce profil n'appliquerait : le formulaire ne les rend pas et la route ne les écrit pas.
	 */
	public function testAnOrderByDateSavesItsPaymentAndNoAbsence(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eContract] = $this->scene();

		$eContractOrder = $this->contract($eProducer, $this->day(30), $this->day(120), Contract::ORDER_BY_DATE);

		$properties = ['absencesMin', 'absencesMax', 'absence', 'absenceDelay', 'saleDelay'];

		$blockSeason = $this->block($this->settings($eProducer, $eContract), 'amap/contract:doUpdateSettings');
		$blockOrder = $this->block($this->settings($eProducer, $eContractOrder), 'amap/contract:doUpdateSettings');

		foreach($properties as $property) {
			$this->assertTrue(str_contains($blockSeason, 'name="'.$property.'"'), 'témoin : le panier de saison ne propose plus « '.$property.' »');
			$this->assertFalse(str_contains($blockOrder, 'name="'.$property.'"'), 'une commande par date propose « '.$property.' », qu\'aucun écran de ce profil n\'applique');
		}

		// L'entrée en cours de saison garde son effet sur ce profil, la souscription tardive et le
		// minimum ramené à ce qui reste, mais le montant d'une commande par date est la somme de ses cases :
		// chaque profil propose l'option que le describer lui donne, et les deux diffèrent.
		$prorata = fn(Contract $eContract): string => (ContractUi::p('subscriptionLate')->values)($eContract)[Contract::PRORATA];

		$this->assertFalse($prorata($eContract) === $prorata($eContractOrder), 'une commande par date promet un montant au prorata');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doUpdateSettings', [
			'paymentMode' => Contract::SCHEDULE,
			'invoicing' => Contract::BY_DELIVERY,
			'absencesMin' => '2',
			'absencesMax' => '5',
			'absence' => Contract::DEDUCT,
			'absenceDelay' => $eContractOrder['absenceDelay'] + 3,
			'saleDelay' => $eContractOrder['saleDelay'] + 2
		] + $this->settingsPosted($eContractOrder)), 'les réglages d\'une commande par date ne s\'enregistrent pas');

		$eContractSaved = Contract::model()
			->select(['paymentMode', 'invoicing', 'absencesMin', 'absencesMax', 'absence', 'absenceDelay', 'saleDelay'])
			->whereId($eContractOrder['id'])
			->get();

		$this->assertEquals(Contract::SCHEDULE, $eContractSaved['paymentMode'], 'le mode de règlement d\'une commande par date n\'est pas écrit');
		$this->assertEquals(Contract::BY_DELIVERY, $eContractSaved['invoicing'], 'la facturation d\'une commande par date n\'est pas écrite');

		foreach($properties as $property) {
			$this->assertEquals($eContractOrder[$property], $eContractSaved[$property], 'une commande par date écrit « '.$property.' »');
		}

	}

	/**
	 * Le délai de changement de produit que l'onglet montre sur une saison de paniers s'enregistre
	 * avec le reste des réglages, et une valeur sous son minimum est refusée sous son champ sans rien
	 * écrire.
	 */
	public function testASeasonBasketSavesItsChangeDelay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer] = $this->scene(season: TRUE);

		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));

		$changeDelay = fn() => Contract::model()->select('changeDelay')->whereId($eContract['id'])->get()['changeDelay'];

		$this->assertEquals(3, $changeDelay(), 'témoin : le délai neuf n\'est pas celui du schéma');

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doUpdateSettings', ['changeDelay' => '5'] + $this->settingsPosted($eContract)),
			'un délai de changement de produit est refusé'
		);

		$this->assertEquals(5, $changeDelay(), 'le délai de changement de produit n\'est pas écrit');

		$this->assertEquals(
			[\FailAction::class, 'Contract::changeDelay.check'],
			$this->executePage('amap/contract:doUpdateSettings', ['changeDelay' => '0'] + $this->settingsPosted($eContract)),
			'un délai de changement de produit à 0 n\'est pas refusé'
		);

		$this->assertEquals(5, $changeDelay(), 'le délai refusé est écrit');

	}

	/**
	 * Un contrat de commande par date ferme ses commandes à son propre délai, plus tôt ou plus tard que
	 * l'AMAP, qui les ferme la veille de la distribution dans le décor (`configure()`). Un délai de 0
	 * ferme au début de la distribution : refusé sous son champ tant qu'une date du contrat n'a pas de
	 * créneau, celles du décor n'en ayant pas, il passe quand chacune en a un. Il les ferme après leur
	 * ouverture, 3 jours avant la distribution dans le même décor : un délai qui l'atteint est refusé de
	 * même, y compris gardé tel quel sous une ouverture que l'AMAP a resserrée : le contrat se corrige à
	 * son prochain enregistrement. L'ouverture ne borne le délai que boutique en ligne allumée : éteinte,
	 * le délai refusé passe, et rallumée, la boutique laisse ce contrat déjà fermé, qui bute de même.
	 */
	public function testAnOrderByDateClosesItsOrdersAtItsOwnDelay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer] = $this->scene(season: TRUE);

		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120), Contract::ORDER_BY_DATE);

		$this->enableShop($eProducer['amap']);

		$orderDelay = fn() => Contract::model()->select('orderDelay')->whereId($eContract['id'])->get()['orderDelay'];

		$this->assertEquals(
			[\FailAction::class, 'Contract::orderDelay.afterSlot'],
			$this->executePage('amap/contract:doUpdateSettings', ['orderDelay' => '0'] + $this->settingsPosted($eContract)),
			'des commandes fermées le jour même d\'une distribution sans créneau ne sont pas refusées'
		);

		$this->assertEquals(NULL, $orderDelay(), 'le délai refusé est écrit');

		// L'AMAP ouvre ses commandes 3 jours avant la distribution (`configure()`) : un contrat qui les
		// ferme ce jour-là, ou plus tôt, ne laisse aucun moment pour commander.
		foreach(['3', '4'] as $posted) {
			$this->assertEquals(
				[\FailAction::class, 'Contract::orderDelay.beforeStart'],
				$this->executePage('amap/contract:doUpdateSettings', ['orderDelay' => $posted] + $this->settingsPosted($eContract)),
				'des commandes fermées '.$posted.' jours avant la distribution, quand l\'AMAP les ouvre 3 jours avant, ne sont pas refusées'
			);
		}

		$this->assertEquals(NULL, $orderDelay(), 'un délai qui ferme avant l\'ouverture est écrit');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doUpdateSettings', ['orderDelay' => '2'] + $this->settingsPosted($eContract)), 'des commandes fermées avant celles de l\'AMAP et après leur ouverture sont refusées');
		$this->assertEquals(2, $orderDelay(), 'le délai accepté n\'est pas écrit');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doUpdateSettings', ['orderDelay' => '1'] + $this->settingsPosted($eContract)), 'des commandes fermées en même temps que celles de l\'AMAP sont refusées');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doUpdateSettings', $this->settingsPosted($eContract)), 'un délai vidé est refusé');
		$this->assertEquals(NULL, $orderDelay(), 'un délai vidé ne rend pas la main à l\'AMAP');

		// La ligne « Commandes » de la dernière marche règle le même champ par sa règle, sous la même étape.
		$this->assertEquals(
			[\FailAction::class, 'Contract::orderDelay.afterSlot'],
			$this->executePage('amap/contract:doUpdateRule', ['id' => $eContract['id'], 'rule' => ContractLib::RULE_ORDERS, 'orderDelay' => '0']),
			'la règle des commandes laisse fermer le jour même d\'une distribution sans créneau'
		);

		$this->assertEquals(
			[\FailAction::class, 'Contract::orderDelay.beforeStart'],
			$this->executePage('amap/contract:doUpdateRule', ['id' => $eContract['id'], 'rule' => ContractLib::RULE_ORDERS, 'orderDelay' => '3']),
			'la règle des commandes laisse fermer le jour où elles ouvrent'
		);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doUpdateRule', ['id' => $eContract['id'], 'rule' => ContractLib::RULE_ORDERS, 'orderDelay' => '2']), 'la règle des commandes refuse un délai plus long que celui de l\'AMAP');
		$this->assertEquals(2, $orderDelay(), 'la règle des commandes n\'écrit pas le délai');

		// Chaque distribution reçoit un créneau, écrit sans `build()` : le décor n'a besoin que de son
		// heure, que les règles de saisie du créneau ont déjà leurs propres cas (`Distribution.t.php`).
		Distribution::model()
			->whereAmap($this->getStructure($this->amap))
			->update(['slotStart' => '17:00', 'slotEnd' => '19:00']);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doUpdateSettings', ['orderDelay' => '0'] + $this->settingsPosted($eContract)), 'des commandes fermées au début de chaque distribution, chacune avec son créneau, sont refusées');
		$this->assertEquals(0, $orderDelay(), 'le délai de 0 accepté n\'est pas écrit');

		// L'AMAP élargit ensuite sa fenêtre au-delà du délai du contrat. Sans `build()` : le décor pose
		// la fenêtre que ce cas éprouve, et `configure()` a déjà fait valider la forme de la fenêtre.
		$eConfiguration = ConfigurationLib::readByStructure($this->getStructure($this->amap));
		$eConfiguration['orderStartDays'] = 5;
		$eConfiguration['orderEndDays'] = 3;

		ConfigurationLib::update($eConfiguration, ['orderStartDays', 'orderEndDays']);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doUpdateSettings', ['orderDelay' => '2', 'places' => '40'] + $this->settingsPosted($eContract)), 'un délai plus court que celui de l\'AMAP est refusé');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doUpdateSettings', ['orderDelay' => '4'] + $this->settingsPosted($eContract)), 'un délai dans la fenêtre élargie est refusé');
		$this->assertEquals(
			[\FailAction::class, 'Contract::orderDelay.beforeStart'],
			$this->executePage('amap/contract:doUpdateSettings', ['orderDelay' => '5'] + $this->settingsPosted($eContract)),
			'un délai qui ferme à l\'ouverture de la fenêtre élargie passe'
		);

		// L'AMAP resserre ensuite son ouverture sous le délai du contrat, que les réglages repostent.
		$eConfiguration['orderStartDays'] = 2;
		$eConfiguration['orderEndDays'] = 1;

		ConfigurationLib::update($eConfiguration, ['orderStartDays', 'orderEndDays']);

		$this->assertEquals(
			[\FailAction::class, 'Contract::orderDelay.beforeStart'],
			$this->executePage('amap/contract:doUpdateSettings', ['orderDelay' => '4', 'places' => '41'] + $this->settingsPosted($eContract)),
			'un délai gardé tel quel qui ferme avant l\'ouverture resserrée de l\'AMAP passe'
		);
		$this->assertEquals(4, $orderDelay(), 'le délai gardé refusé n\'est plus celui du contrat');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doUpdateSettings', ['orderDelay' => '1', 'places' => '41'] + $this->settingsPosted($eContract)), 'un délai corrigé sous l\'ouverture resserrée est refusé');
		$this->assertEquals(1, $orderDelay(), 'le délai corrigé n\'est pas écrit');

		// Ce que l'onglet Paramètres prépare pour signaler son champ dès l'affichage : le délai corrigé tient.
		$this->assertTrue($this->settingsPrepared($eContract)->acceptOrderDelay(1), 'un délai enregistré sous l\'ouverture se montre en erreur dans les réglages');

		// L'AMAP ouvre ses commandes le jour de la distribution et les ferme à la même heure : aucun
		// délai ne laisse de moment pour commander. Sans `build()`, pour la raison écrite plus haut.
		$eConfiguration['orderStartDays'] = 0;
		$eConfiguration['orderEndDays'] = 0;

		ConfigurationLib::update($eConfiguration, ['orderStartDays', 'orderEndDays']);

		foreach(['0', '1'] as $posted) {
			$this->assertEquals(
				[\FailAction::class, 'Contract::orderDelay.beforeStart'],
				$this->executePage('amap/contract:doUpdateSettings', ['orderDelay' => $posted] + $this->settingsPosted($eContract)),
				'des commandes fermées '.$posted.' jour avant la distribution, quand l\'AMAP les ouvre le jour même, ne sont pas refusées'
			);
		}

		$this->assertEquals(1, $orderDelay(), 'un délai qui ferme à l\'ouverture du jour de la distribution est écrit');

		// Sans `build()` : l'interrupteur de la boutique a ses cas (`AmapShopOptionTest`).
		$eConfiguration['features'] = array_values(array_diff($eConfiguration['features'], ['shop']));

		ConfigurationLib::update($eConfiguration, ['features']);
		$this->forgetSeed();

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doUpdateSettings', ['orderDelay' => '4'] + $this->settingsPosted($eContract)), 'sans boutique en ligne, l\'ouverture refuse encore un délai');
		$this->assertEquals(4, $orderDelay(), 'sans boutique en ligne, le délai n\'est pas écrit');

		// La boutique rallumée sous ce délai, qui dépasse l'ouverture : l'interrupteur ne le refuse pas,
		// et le contrat, sorti déjà fermé, bute à son prochain enregistrement.
		$eConfiguration = ConfigurationLib::readByStructure($this->getStructure($this->amap));

		$fw = new \FailWatch();
		$eConfiguration->build(['features'], ['feature' => 'shop', 'value' => '1']);

		$this->assertEquals([], $fw->get(), 'l\'interrupteur refuse d\'allumer la boutique sous un délai qui dépasse l\'ouverture');

		ConfigurationLib::update($eConfiguration, ['features']);
		$this->forgetSeed();

		$this->assertEquals(
			[\FailAction::class, 'Contract::orderDelay.beforeStart'],
			$this->executePage('amap/contract:doUpdateSettings', ['orderDelay' => '4', 'places' => '42'] + $this->settingsPosted($eContract)),
			'boutique rallumée, un délai qui dépasse l\'ouverture passe à l\'enregistrement suivant'
		);

		// Le délai enregistré, 4 jours sous une ouverture le jour même, se montre en erreur dès l'affichage
		// des réglages : le champ porte une borne que le navigateur refuserait à l'envoi sans rien dire.
		$eContractPrepared = $this->settingsPrepared($eContract);

		$this->assertEquals(4, $eContractPrepared['orderDelay'], 'témoin : le délai enregistré n\'est plus celui que l\'envoi refusé a laissé');
		$this->assertFalse($eContractPrepared->acceptOrderDelay($eContractPrepared['orderDelay']), 'un délai enregistré au-delà de l\'ouverture ne se montre pas en erreur dans les réglages');

	}

	/**
	 * Aucun règlement en ligne n'est proposé aux adhérents : le formulaire ne rend pas l'interrupteur
	 * « Paiement en ligne », et la route ignore la valeur qu'un POST forgé lui enverrait. La colonne
	 * garde ce qu'elle portait.
	 *
	 * Le témoin est le voisin du même bloc, `paymentCheckOrder`, qui est rendu et s'enregistre : il
	 * prouve que la route a bien écrit, donc que l'absence d'écriture de `paymentOnline` n'est pas un
	 * refus de toute la requête.
	 */
	public function testPaymentOnlineIsHidden(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eContract] = $this->scene();

		$block = $this->block($this->settings($eProducer, $eContract), 'amap/contract:doUpdateSettings');

		$this->assertTrue(str_contains($block, 'name="paymentCheckOrder"'), 'témoin : le formulaire des réglages ne rend plus l\'ordre des chèques');
		$this->assertFalse(str_contains($block, 'name="paymentOnline"'), 'le formulaire rend encore l\'interrupteur du paiement en ligne');

		// Le chèque parmi les moyens, sans quoi l'ordre des chèques n'est pas demandé et garde sa valeur.
		$methods = [
			\payment\MethodLib::getByFqn($eContract['producer']['producer'], \payment\MethodLib::CASH)['id'],
			\payment\MethodLib::getByFqn($eContract['producer']['producer'], \payment\MethodLib::CHECK)['id']
		];

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doUpdateSettings', ['paymentOnline' => '1', 'paymentCheckOrder' => 'Ordre D4', 'paymentMethods' => $methods] + $this->settingsPosted($eContract)),
			'la route refuse les réglages quand un POST porte paymentOnline'
		);

		$eContractRead = Contract::model()
			->select(['paymentOnline', 'paymentCheckOrder'])
			->whereId($eContract['id'])
			->get();

		$this->assertEquals('Ordre D4', $eContractRead['paymentCheckOrder'], 'témoin : la route n\'a pas écrit les réglages postés');
		$this->assertFalse($eContractRead['paymentOnline'], 'un POST forgé allume encore le paiement en ligne');

	}

	/**
	 * Les moyens acceptés (D3), par les noms que le formulaire rend : deux cases cochées font l'aller
	 * et le retour, relues en base puis recochées sur l'écran ; toutes décochées, la colonne revient à
	 * la liste vide. Le navigateur ne poste alors rien sous ce nom, et c'est le cast en tableau qui
	 * vide la colonne (`framework/util/test/CheckboxesEmpty.t.php` le déclare pour ce champ).
	 *
	 * La cagnotte n'est pas offerte : c'est un mode de règlement du contrat, pas un moyen. La carte
	 * en ligne non plus, une souscription n'ouvrant pas de règlement en ligne. Un POST forgé qui
	 * coche la cagnotte est refusé par l'étape `available`, qui juge sur la même liste que l'écran.
	 */
	public function testPaymentMethodsRoundTrip(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eContract] = $this->scene();

		$eStructure = $this->getStructure($this->structureFirst);

		$methods = [
			\payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK)['id'],
			\payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CASH)['id']
		];
		sort($methods);

		$eMethodWallet = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::WALLET);

		if($this->assertDecorPresent($eMethodWallet->notEmpty(), 'la cagnotte de la structure productrice, sans laquelle son absence du formulaire ne prouverait rien') === FALSE) {
			return;
		}

		$block = $this->block($this->settings($eProducer, $eContract), 'amap/contract:doUpdateSettings');

		$this->assertEquals('paymentMethods[]', $this->getName($block, $methods[0]), 'témoin : le chèque n\'est pas une case des moyens acceptés');
		$this->assertEquals(NULL, $this->getName($block, $eMethodWallet['id']), 'le formulaire offre la cagnotte parmi les moyens acceptés');
		$this->assertEquals(NULL, $this->getName($block, \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::ONLINE_CARD)['id']), 'le formulaire offre la carte en ligne, qu\'une souscription n\'ouvre pas');

		$input = $this->check($block, 'paymentMethods', $methods);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doUpdateSettings', $input + $this->settingsPosted($eContract)),
			'les moyens cochés sur le formulaire ne sont pas acceptés par la route'
		);

		$this->assertEquals(
			$methods,
			$this->reread(Contract::model(), $eContract['id'], 'paymentMethods'),
			'le contrat ne porte pas tous les moyens cochés : '.json_encode($input)
		);

		$this->assertReturns(
			$methods,
			$this->block($this->settings($eProducer, $eContract), 'amap/contract:doUpdateSettings'),
			$this->getName($block, $methods[0]),
			'paymentMethods'
		);

		// Un règlement à chaque distribution sans aucun moyen laisserait l'adhérent sans rien pour
		// régler : la colonne garde les moyens cochés avant.
		$this->assertEquals(
			[\FailAction::class, 'Contract::paymentMethods.empty'],
			$this->executePage('amap/contract:doUpdateSettings', ['paymentMethods' => []] + $this->settingsPosted($eContract)),
			'la route accepte un règlement à chaque distribution sans aucun moyen coché'
		);

		$this->assertEquals($methods, $this->reread(Contract::model(), $eContract['id'], 'paymentMethods'), 'le refus a vidé la colonne');

		// La cagnotte n'en demande aucun : décocher tous les moyens vide alors la colonne.
		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doUpdateSettings', ['paymentMode' => Contract::WALLET, 'paymentMethods' => []] + $this->settingsPosted($eContract)),
			'la route refuse la cagnotte sans aucun moyen coché'
		);

		$this->assertEquals([], $this->reread(Contract::model(), $eContract['id'], 'paymentMethods'), 'décocher tous les moyens ne vide pas la colonne');

		// L'ordre de `getPropertiesPayment()` : l'étape lit le mode posté, et non celui de la ligne.
		// Construite avant lui, elle lirait encore la cagnotte et laisserait passer la liste vide.
		$this->assertEquals(
			[\FailAction::class, 'Contract::paymentMethods.empty'],
			$this->executePage('amap/contract:doUpdateSettings', ['paymentMethods' => []] + $this->settingsPosted($eContract)),
			'le passage de la cagnotte à un règlement à chaque distribution accepte une liste vide'
		);

		$this->assertEquals(Contract::WALLET, Contract::model()->select('paymentMode')->whereId($eContract['id'])->get()['paymentMode'], 'le refus a écrit le mode');

		$this->assertEquals(
			[\FailAction::class, 'Contract::paymentMethods.available'],
			$this->executePage('amap/contract:doUpdateSettings', [
				'paymentMethods' => [$methods[0], $eMethodWallet['id']]
			] + $this->settingsPosted($eContract)),
			'un POST forgé qui coche la cagnotte n\'est pas refusé par l\'étape available'
		);
		$this->assertEquals([], $this->reread(Contract::model(), $eContract['id'], 'paymentMethods'), 'un POST forgé écrit la cagnotte parmi les moyens acceptés');

	}

	/**
	 * L'effet de commerce est un règlement entre professionnels : les réglages ne l'offrent pas, un
	 * POST forgé qui le coche est refusé par l'étape `available` de `build()`, et un contrat qui le
	 * porterait ne le donne plus à lire parmi ses moyens acceptés.
	 */
	public function testBillExchangeIsNeitherOfferedNorAccepted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eContract] = $this->scene();

		$eStructure = $this->getStructure($this->structureFirst);

		$eMethodCheck = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);
		$eMethodBillExchange = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::BILL_EXCHANGE);

		if($this->assertDecorPresent($eMethodBillExchange->notEmpty() and $eMethodBillExchange['status'] === \payment\Method::ACTIVE, 'l\'effet de commerce actif de la structure productrice, sans lequel son absence du formulaire ne prouverait rien') === FALSE) {
			return;
		}

		$block = $this->block($this->settings($eProducer, $eContract), 'amap/contract:doUpdateSettings');

		$this->assertEquals('paymentMethods[]', $this->getName($block, $eMethodCheck['id']), 'témoin : le chèque n\'est pas une case des moyens acceptés');
		$this->assertEquals(NULL, $this->getName($block, $eMethodBillExchange['id']), 'le formulaire offre l\'effet de commerce parmi les moyens acceptés');

		$this->assertEquals(
			[\FailAction::class, 'Contract::paymentMethods.available'],
			$this->executePage('amap/contract:doUpdateSettings', [
				'paymentMethods' => [$eMethodCheck['id'], $eMethodBillExchange['id']]
			] + $this->settingsPosted($eContract)),
			'un POST forgé qui coche l\'effet de commerce n\'est pas refusé par l\'étape available'
		);
		$this->assertFalse(in_array($eMethodBillExchange['id'], $this->reread(Contract::model(), $eContract['id'], 'paymentMethods'), TRUE), 'un POST forgé écrit l\'effet de commerce parmi les moyens acceptés');

		// En mémoire seulement : `build()` refuse justement cette valeur, et c'est la lecture d'un
		// contrat qui la porterait déjà qui s'éprouve ici.
		$eContract['paymentMethods'] = [$eMethodCheck['id'], $eMethodBillExchange['id']];

		$this->assertEquals([$eMethodCheck['id']], ContractLib::getPaymentMethods($eContract)->getIds(), 'un contrat qui porte l\'effet de commerce le donne à lire parmi ses moyens acceptés');

	}

	/**
	 * Le moyen par défaut, sous l'échéancier, par les radios que le formulaire rend : un contrat qui
	 * n'en a pas choisi coche le chèque, le choix posté s'enregistre et revient coché. Un moyen que le
	 * contrat n'accepte pas, ou d'une autre structure, est refusé par l'étape `accepted`. Sous un autre
	 * mode, le champ masqué se poste quand même : `kept` garde le choix enregistré, sans le juger.
	 */
	public function testPaymentMethodDefaultRoundTrip(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eContract] = $this->scene();

		$eStructure = $this->getStructure($this->structureFirst);

		$eMethodCheck = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);
		$eMethodCash = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CASH);
		$eMethodTransfer = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::TRANSFER);
		$eMethodOther = \payment\MethodLib::getByFqn($this->getStructure($this->structureSecond), \payment\MethodLib::CASH);

		if($this->assertDecorPresent($eMethodCheck->notEmpty() and $eMethodCash->notEmpty() and $eMethodTransfer->notEmpty() and $eMethodOther->notEmpty(), 'le chèque, les espèces et le virement de la structure productrice, les espèces d\'une autre structure') === FALSE) {
			return;
		}

		$schedule = [
			'paymentMode' => Contract::SCHEDULE,
			'paymentMethods' => [$eMethodCheck['id'], $eMethodCash['id']]
		] + $this->settingsPosted($eContract);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doUpdateSettings', $schedule),
			'l\'échéancier sans moyen par défaut n\'est pas accepté par la route'
		);

		$read = fn(): ?int => Contract::model()->select('paymentMethodDefault')->whereId($eContract['id'])->get()['paymentMethodDefault']['id'] ?? NULL;

		$block = $this->block($this->settings($eProducer, $eContract), 'amap/contract:doUpdateSettings');

		$this->assertEquals([$eMethodCheck['id']], $this->getRadiosChecked($block, 'paymentMethodDefault'), 'sans choix, le formulaire ne coche pas le chèque accepté');

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doUpdateSettings', ['paymentMethodDefault' => (string)$eMethodCash['id']] + $schedule),
			'le moyen par défaut choisi parmi les moyens acceptés n\'est pas accepté par la route'
		);

		$this->assertEquals($eMethodCash['id'], $read(), 'le moyen par défaut posté n\'est pas enregistré');
		$this->assertEquals([$eMethodCash['id']], $this->getRadiosChecked($this->block($this->settings($eProducer, $eContract), 'amap/contract:doUpdateSettings'), 'paymentMethodDefault'), 'l\'écran relu ne coche pas le moyen par défaut enregistré');

		foreach(['un moyen que le contrat n\'accepte pas' => $eMethodTransfer, 'un moyen d\'une autre structure' => $eMethodOther] as $case => $eMethod) {

			$this->assertEquals(
				[\FailAction::class, 'Contract::paymentMethodDefault.accepted'],
				$this->executePage('amap/contract:doUpdateSettings', ['paymentMethodDefault' => (string)$eMethod['id']] + $schedule),
				'la route accepte '.$case.' comme moyen par défaut'
			);

			$this->assertEquals($eMethodCash['id'], $read(), 'le refus de '.$case.' a changé le moyen par défaut');

		}

		// Sous un autre mode, le champ masqué reposte une valeur que personne ne voit.
		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doUpdateSettings', ['paymentMethodDefault' => (string)$eMethodTransfer['id']] + $this->settingsPosted($eContract)),
			'hors échéancier, la route refuse le moyen par défaut masqué'
		);

		$this->assertEquals($eMethodCash['id'], $read(), 'hors échéancier, le moyen par défaut masqué remplace celui qui est enregistré');

	}

	/**
	 * Le moyen que le formulaire coche est lu parmi les moyens qu'une échéance accepte
	 * (`SubscriptionPaymentLib::getMethodsByContract()`), comme le pointage le lira : la carte cochée
	 * reste choisie quel que soit le réglage de la recharge par carte, qui ne fait que cacher sa case,
	 * et un contrat passé à l'échéancier sans moyen nommé, qui les accepte tous, coche le chèque.
	 */
	public function testPaymentMethodDefaultReadsTheMethodsAPaymentAccepts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eContract] = $this->scene();

		$eStructure = $this->getStructure($this->structureFirst);

		$eMethodCheck = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);
		$eMethodCard = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CARD);

		if($this->assertDecorPresent($eMethodCheck->notEmpty() and $eMethodCard->notEmpty(), 'le chèque et la carte de la structure productrice') === FALSE) {
			return;
		}

		$checked = fn(): array => $this->getRadiosChecked($this->block($this->settings($eProducer, $eContract), 'amap/contract:doUpdateSettings'), 'paymentMethodDefault');

		$schedule = [
			'paymentMode' => Contract::SCHEDULE,
			'paymentMethods' => [$eMethodCheck['id'], $eMethodCard['id']]
		] + $this->settingsPosted($eContract);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doUpdateSettings', ['paymentMethodDefault' => (string)$eMethodCard['id']] + $schedule),
			'la carte cochée n\'est pas acceptée comme moyen par défaut'
		);

		$this->assertEquals([$eMethodCard['id']], $checked(), 'le formulaire ne coche pas la carte, que le pointage accepte');

		// Le décor veut un contrat d'avant le réglage des moyens, que `build()` refuserait sous l'échéancier.
		Contract::model()->update($eContract, ['paymentMethods' => [], 'paymentMethodDefault' => new \payment\Method()]);

		$this->assertEquals([$eMethodCheck['id']], $checked(), 'un contrat qui ne nomme aucun moyen ne coche pas le chèque, que le pointage accepte');

	}

	/**
	 * La description du contrat, par le formulaire des réglages : posée, elle s'enregistre et revient
	 * dans son champ ; au-delà de la borne du schéma, la route la refuse sous son champ ; effacée, elle
	 * s'enregistre vide.
	 */
	public function testDescriptionRoundTrip(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eContract] = $this->scene();

		$read = fn(): ?string => Contract::model()->select('description')->whereId($eContract['id'])->get()['description'];

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doUpdateSettings', ['description' => 'Confitures bio, 50 parfums au choix'] + $this->settingsPosted($eContract)),
			'la description n\'est pas acceptée par la route'
		);

		$this->assertEquals('Confitures bio, 50 parfums au choix', $read(), 'la description postée n\'est pas enregistrée');

		$block = $this->block($this->settings($eProducer, $eContract), 'amap/contract:doUpdateSettings');

		$this->assertTrue(str_contains($block, 'name="description"') and str_contains($block, 'value="Confitures bio, 50 parfums au choix"'), 'l\'écran relu ne reprend pas la description dans un champ nommé `description`');

		[, $max] = Contract::model()->getPropertyRange('description');

		$this->assertEquals(
			[\FailAction::class, 'Contract::description.check'],
			$this->executePage('amap/contract:doUpdateSettings', ['description' => str_repeat('a', $max + 1)] + $this->settingsPosted($eContract)),
			'la route accepte une description plus longue que la borne du schéma'
		);

		$this->assertEquals('Confitures bio, 50 parfums au choix', $read(), 'le refus a changé la description');

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doUpdateSettings', ['description' => ''] + $this->settingsPosted($eContract)),
			'une description effacée n\'est pas acceptée par la route'
		);

		$this->assertEquals(NULL, $read(), 'une description effacée ne s\'enregistre pas vide');

	}

	/** Les valeurs que ce groupe de radios rend cochées. */
	private function getRadiosChecked(string $block, string $name): array {

		preg_match_all('/<input[^>]*>/', $block, $matches);

		$values = [];

		foreach($matches[0] as $tag) {

			if(
				str_contains($tag, 'type="radio"') and
				str_contains($tag, 'name="'.$name.'"') and
				str_contains($tag, 'checked') and
				preg_match('/value="([^"]*)"/', $tag, $value) === 1
			) {
				$values[] = (int)$value[1];
			}

		}

		return $values;

	}

	/**
	 * Ce que le formulaire des réglages reposte autour des cases, toutes ses rubriques à la fois : il
	 * n'y a plus qu'un `<form>` et qu'un « Enregistrer », donc une route qui ne recevrait qu'une
	 * rubrique effacerait tout le reste.
	 */
	private function settingsPosted(Contract $eContract): array {

		return [
			'id' => $eContract['id'],
			'places' => '',
			'subscriptionEndAt' => '',
			'subscriptionDelay' => '',
			'subscriptionLate' => $eContract['subscriptionLate'],
			'distributionsMin' => '',
			'absencesMin' => '',
			'absencesMax' => '',
			'absence' => $eContract['absence'],
			'absenceDelay' => $eContract['absenceDelay'],
			'changeDelay' => (string)$eContract['changeDelay'],
			'saleDelay' => $eContract['saleDelay'],
			'orderDelay' => '',
			'paymentMode' => Contract::SALE,
			// Un moyen au moins, qu'un règlement à chaque distribution exige (étape `empty`), et les
			// espèces, qui n'ouvrent aucun autre réglage.
			'paymentMethods' => [\payment\MethodLib::getByFqn($eContract['producer']['producer'], \payment\MethodLib::CASH)['id']],
			'invoicing' => Contract::MONTHLY,
			'paymentIban' => '',
			'paymentTransferLabel' => '',
			'paymentCheckOrder' => '',
			'conditions' => ''
		];

	}

	/* ------------------------------------------------------------------ le décor de ce fichier */

	/**
	 * Un contrat brouillon chez un producteur rattaché.
	 *
	 * `$season` pose en plus une saison de jeudis tenue par le producteur : le plafond des échéances
	 * est le nombre de distributions du contrat, donc sans elle toute date serait refusée (`tooMany`).
	 *
	 * @return array{0: Producer, 1: Contract}
	 */
	private function scene(bool $season = FALSE): array {

		$eStructureAmap = $this->getStructure($this->amap);

		// Le décor se monte au nom du propriétaire de l'AMAP, et l'écran des Réglages est celui du
		// producteur : c'est sa structure que la page garde par `canSelling()`, et c'est parce qu'il la
		// gère que `Contract::canPrepare()` lui ouvre les réglages.
		$this->connect(self::USER);

		$eProducer = $this->link($this->structureFirst);

		if($season) {

			$this->configure($eStructureAmap);

			$cDistribution = $this->season($eStructureAmap);

			$cDistributionHeld = new \Collection();

			foreach($cDistribution as $eDistribution) {
				$cDistributionHeld[$eDistribution['id']] = $eDistribution;
			}

			DistributionHolderLib::synchronizeByProducer($eProducer, $cDistribution, $cDistributionHeld);

		}

		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));

		$this->connect($this->userProducer);

		return [$eProducer, $eContract];

	}

	/** Un rattachement actif de la structure passée, sur l'AMAP du décor. */
	private function link(int $structure): Producer {

		$eProducer = new Producer([
			'amap' => $this->getStructure($this->amap),
			'producer' => $this->getStructure($structure),
			'user' => $this->getUser($this->userProducer)
		]);

		$this->createProducer($eProducer, $this->getUser($this->userProducer));

		return Producer::model()
			->select(Producer::getSelection())
			->whereId($eProducer['id'])
			->get();

	}

	/** Un contrat brouillon, relu avec la sélection que les portes et les Lib attendent. */
	private function contract(Producer $eProducer, string $startAt, string $endAt, string $profile = Contract::SEASON_BASKET): Contract {

		// Un contrat ne s'ouvre que chez qui tient une date : le producteur qui n'en tient encore aucune
		// en reçoit une, loin de la période passée (`holdDate()`).
		if(DistributionHolderLib::countUpcomingByProducer($eProducer) === 0) {
			$this->holdDate($eProducer);
		}

		// Le compte que la page pose avant de construire (`Contract::startAt.heldDates`), sur une copie :
		// le rattachement de l'appelant ne garde pas un compte que ses dates peuvent démentir ensuite.
		$eProducer = clone $eProducer;
		$eProducer['holds'] = DistributionHolderLib::countUpcomingByProducer($eProducer);

		$eContract = ContractLib::getNew($eProducer);

		$fw = new \FailWatch();

		$eContract->build(ContractLib::getPropertiesCreate(), [
			'name' => 'zzTest contrat '.uniqid(),
			'profile' => $profile,
			'startAt' => $startAt,
			'endAt' => $endAt,
			'subscriptionEndAt' => '',
			'places' => ''
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('contrat refusé : '.json_encode($fw->get())));

		ContractLib::create($eContract);

		return ContractLib::getByProducerAndId($eProducer, $eContract['id']);

	}

	private function day(int $days): string {
		return new \DateTimeImmutable(\Clock::date())->modify(($days >= 0 ? '+' : '').$days.' days')->format('Y-m-d');
	}

	/* ------------------------------------------------------------------ le formulaire, lu et rejoué */

	/**
	 * Le formulaire d'une route dans un écran.
	 *
	 * Il est repéré par l'adresse que `FormUi::openAjax()` pose en `data-ajax-form` : c'est le seul
	 * repère du document qui ne dépende ni du nom des champs ni du wrapper des groupes, donc le seul
	 * qui puisse servir à les juger.
	 */
	private function block(string $html, string $route): string {

		$start = strpos($html, 'data-ajax-form="/'.$route.'"');

		if($start === FALSE) {
			return '';
		}

		$end = strpos($html, '</form>', $start);

		return $end === FALSE ? substr($html, $start) : substr($html, $start, $end - $start);

	}

	/** Le contrat tel que l'onglet Réglages le prépare (`ContractLib::prepareSettings()`). */
	private function settingsPrepared(Contract $eContract): Contract {

		$eContractPrepared = ContractLib::getById($eContract['id'], Contract::getSelection());

		ContractLib::prepareSettings($eContractPrepared);

		return $eContractPrepared;

	}

	/** L'onglet Réglages, rendu sur ce que sa page prépare. */
	private function settings(Producer $eProducer, Contract $eContract): string {

		return $this->renderView(
			'ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'].'/contrats/'.$eContract['id'].'/reglages',
			'amap/contract',
			'/ferme/{id}/amap/{amap}/contrats/{contract@int}/reglages'
		);

	}

	/**
	 * L'onglet Paramétrage de la ferme dans l'AMAP, rendu sur ce que sa page prépare.
	 *
	 * ⚠️ La mémoïsation de `ProducerLib::getMemorizedByProducer()` est vidée avant le rendu. Elle est
	 * juste en production, où une requête ne rend qu'un écran ; ici le même processus rend l'écran,
	 * écrit, puis le rend de nouveau, et le second rendu verrait la ligne d'avant l'écriture.
	 */
	private function tab(Producer $eProducer): string {

		new \ReflectionProperty(ProducerLib::class, 'cProducerByProducer')->setValue(NULL, []);

		return $this->renderView(
			'ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'].'/retrait',
			'amap/index',
			'/ferme/{id}/amap/{amap}/retrait'
		);

	}

	/**
	 * Ce que chaque interrupteur d'absence poste, indexé par le membre qu'il porte : ses attributs
	 * `post-*`, que `Element.post()` (`lime.js`) envoie tels quels.
	 *
	 * @return array<string, array<string, string>>
	 */
	private function absenceSwitches(string $html): array {

		$switches = [];

		preg_match_all('/<button [^>]*data-ajax="\/amap\/producer:doUpdateAbsence"[^>]*>/', $html, $tags);

		foreach($tags[0] as $tag) {

			preg_match_all('/post-([a-z-]+)="([^"]*)"/', $tag, $attributes, PREG_SET_ORDER);

			$input = [];

			foreach($attributes as [, $name, $value]) {
				$input[$name] = $value;
			}

			$switches[$input['by'] ?? ''] = $input;

		}

		return $switches;

	}

	/**
	 * Ce que le navigateur poste quand on coche ces cases-là.
	 *
	 * Le nom n'est pas écrit ici, il est lu sur le champ rendu : c'est tout l'intérêt de ce fichier.
	 * `parse_str()` fait ensuite du corps de la requête ce que PHP posera dans `$_POST`, et c'est la
	 * seule étape de la chaîne où les crochets comptent.
	 */
	private function check(string $block, string $property, array $values): array {

		$query = [];

		foreach($values as $value) {

			$name = $this->getName($block, $value);

			if($name === NULL) {
				$this->assertFail('le groupe « '.$property.' » ne rend aucune case pour la valeur '.$value);
				continue;
			}

			$query[] = urlencode($name).'='.urlencode((string)$value);

		}

		parse_str(implode('&', $query), $input);

		return $input;

	}

	/** Le `name` de la case de cette valeur. */
	private function getName(string $block, int $value): ?string {

		$tag = $this->getCheckbox($block, $value);

		if($tag === NULL) {
			return NULL;
		}

		return preg_match('/name="([^"]+)"/', $tag[0], $name) === 1 ? $name[1] : NULL;

	}

	/**
	 * Le nom du `hidden` vide du champ des échéances, et celui de sa date, lu dans le gabarit.
	 *
	 * @return array{0: ?string, 1: ?string}
	 */
	private function getPaymentDatesNames(string $block): array {

		$hidden = preg_match('/<input(?=[^>]*type="hidden")(?=[^>]*value="")[^>]*name="(paymentDates[^"]*)"[^>]*>/', $block, $match) === 1 ? $match[1] : NULL;

		$template = preg_match('/<template id="amap-contract-payment-template">(.*?)<\/template>/s', $block, $match) === 1 ? $match[1] : '';
		$name = preg_match('/<input[^>]*type="date"[^>]*name="([^"]+)"|<input[^>]*name="([^"]+)"[^>]*type="date"/', $template, $match) === 1 ? ($match[1] ?: $match[2]) : NULL;

		return [$hidden, $name];

	}

	/** Ce que le navigateur poste : le `hidden` d'abord, puis une date par ligne. */
	private function datesPosted(string $hidden, string $name, array $dates): array {

		$query = [urlencode($hidden).'='];

		foreach($dates as $date) {
			$query[] = urlencode($name).'='.urlencode($date);
		}

		parse_str(implode('&', $query), $input);

		return $input;

	}

	/** Les dates que l'écran rend en lignes, gabarit exclu. */
	private function getPaymentDatesShown(string $block): array {

		$block = preg_replace('/<template id="amap-contract-payment-template">.*?<\/template>/s', '', $block);

		preg_match_all('/<input[^>]*type="date"[^>]*>/', $block, $matches);

		$dates = [];

		foreach($matches[0] as $tag) {
			if(preg_match('/value="([^"]*)"/', $tag, $value) === 1) {
				$dates[] = $value[1];
			}
		}

		return $dates;

	}

	/**
	 * La case cochable de cette valeur, et sa position dans le document.
	 *
	 * @return ?array{0: string, 1: int}
	 */
	private function getCheckbox(string $block, int $value): ?array {

		preg_match_all('/<input[^>]*>/', $block, $matches, PREG_OFFSET_CAPTURE);

		foreach($matches[0] as [$tag, $offset]) {

			if(
				str_contains($tag, 'type="checkbox"') and
				str_contains($tag, 'value="'.$value.'"')
			) {
				return [$tag, $offset];
			}

		}

		return NULL;

	}

	/**
	 * Le retour : les cases que l'écran relu rend cochées sont exactement celles qui ont été cochées.
	 *
	 * L'aller ne suffit pas à dire que le geste marche. La colonne peut porter les bonnes valeurs et
	 * l'écran n'en recocher aucune : `FormUi::checkboxes()` compare la valeur retenue à celle de
	 * l'option en strict, et les choix sont indexés par des identifiants entiers quand le POST, lui,
	 * n'envoie que des chaînes. L'écart ne se voit ni en base ni dans la réponse de la route, mais
	 * l'utilisateur rouvre ses réglages et les trouve vides.
	 *
	 * Le refus nomme les valeurs, il ne montre pas deux tableaux : ce qui manque est ce qu'il faut
	 * lire pour comprendre.
	 */
	private function assertReturns(array $expected, string $block, ?string $name, string $property): void {

		if($block === '') {
			$this->assertFail('l\'écran relu ne rend plus le formulaire qui porte « '.$property.' » : sans lui, aucune case n\'est cochée et le refus accuserait la normalisation à tort');
			return;
		}

		if($name === NULL) {
			$this->assertFail('le groupe « '.$property.' » ne rend plus aucune case : le retour ne peut pas se peser');
			return;
		}

		$checked = $this->getChecked($block, $name);

		$missing = array_values(array_diff($expected, $checked));
		$extra = array_values(array_diff($checked, $expected));

		$this->assertTrue(
			$missing === [] and $extra === [],
			'l\'écran relu ne recoche pas ce qui vient d\'être enregistré pour « '.$property.' »'
				.($missing === [] ? '' : ', cases restées vides : '.implode(', ', $missing))
				.($extra === [] ? '' : ', cases cochées sans l\'avoir été : '.implode(', ', $extra))
		);

	}

	/** Les valeurs que ce groupe rend cochées. */
	private function getChecked(string $block, string $name): array {

		preg_match_all('/<input[^>]*>/', $block, $matches);

		$values = [];

		foreach($matches[0] as $tag) {

			if(
				str_contains($tag, 'type="checkbox"') === FALSE or
				str_contains($tag, 'name="'.$name.'"') === FALSE or
				str_contains($tag, 'checked="checked"') === FALSE
			) {
				continue;
			}

			if(preg_match('/value="([^"]*)"/', $tag, $value) === 1) {
				$values[] = (int)$value[1];
			}

		}

		sort($values);

		return $values;

	}

	/**
	 * La colonne relue en base, et non l'élément que la route a construit.
	 *
	 * Les identifiants y sont ramenés à des entiers parce que ce contrôle-ci pèse la liste retenue et
	 * elle seule. Le type que la colonne leur donne se juge une ligne plus loin, dans
	 * `assertReturns()`, au seul endroit où il change quelque chose pour l'utilisateur.
	 */
	private function reread(\ModuleModel $mModule, int $id, string $property): array {

		$values = array_map(intval(...), $mModule
			->select($property)
			->whereId($id)
			->get()[$property]);

		sort($values);

		return $values;

	}

}
?>
