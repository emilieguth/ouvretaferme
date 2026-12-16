<?php
namespace amap;

/**
 * Le filtre de la ligne de chiffres de la page Permanences : une adresse (`?filter=`), lue par
 * `DutyLib::getFilter()` et marquée par le serveur.
 *
 * Ce qui est éprouvé ici et qui ne se lit pas dans le code :
 * 1. une valeur hors de `Duty::STAFFINGS`, tapée, forgée ou postée en tableau, rend la grille entière
 *    sans erreur, à l'écran, à l'ouverture d'un panneau comme à la réponse d'un geste ;
 * 2. chaque chiffre est un lien qui garde le défilement, et le chiffre choisi, marqué par le serveur,
 *    mène à la grille entière ;
 * 3. chaque lien de la grille qui ouvre un panneau porte le filtre, et chaque panneau le reposte, par
 *    son formulaire comme par ses gestes sans formulaire ;
 * 4. les quatre réponses qui redessinent (`view/duty.v.php`, `view/volunteer.v.php`) reviennent sous le
 *    filtre reposté, et le lèvent quand le geste a vidé l'état filtré.
 *
 * Le décor est celui des distributions (`DistributionFixtureTest`), une transaction par méthode, sur
 * trois dates : une sans inscrit, une à compléter, une complète.
 *
 * Lancement : dev/test package=amap file=DutyFilter
 */
class DutyFilterTest extends DistributionFixtureTest {

	/** Une AMAP d'un seul point, comme `DutyTest` : ses postes ne se rangent sous aucune bande. */
	protected function season(\structure\Structure $eStructure, int $weeks = 8): \Collection {

		$this->solePoint($eStructure);

		return parent::season($eStructure, $weeks);

	}

	private function amap(): \structure\Structure {

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);

		$this->configure($eStructure);

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['features'] = ['duties'];

		ConfigurationLib::update($eConfiguration, ['features']);

		$this->forgetSeed();

		return $eStructure;

	}

	/**
	 * Trois dates à tenir, une par état, et rien sur les autres : `none` sur la première, `partial` sur
	 * la deuxième, `complete` sur la troisième. Six mois de fenêtre, pour la même raison que `VolunteerTest`.
	 *
	 * @return array{0: Duty, 1: Duty, 2: Duty, 3: Volunteer}
	 */
	private function planning(\structure\Structure $eStructure): array {

		$cDistribution = DutyLib::getStaffable($this->season($eStructure, 26), \Clock::date());

		foreach(DutyLib::getByDistributions($cDistribution) as $cDuty) {

			foreach($cDuty as $eDutyExisting) {
				DutyLib::delete($eDutyExisting, refuseIfTaken: FALSE);
			}

		}

		$distributions = $cDistribution->makeArray(fn(Distribution $eDistribution) => $eDistribution);

		$duties = [];

		foreach([2, 2, 1] as $position => $places) {

			$eDuty = new Duty([
				'distribution' => $distributions[$position],
				'name' => 'zzTest Paniers',
				'places' => $places
			]);

			DutyLib::create($eDuty);

			$duties[] = DutyLib::getById($eDuty['id']);

		}

		$this->signupCustomer($duties[1], $this->customer($eStructure, 'Jeanne'));
		$eVolunteerComplete = $this->signupCustomer($duties[2], $this->customer($eStructure, 'Louis'));

		$this->assertEquals(
			[Duty::STAFFING_NONE => 1, Duty::STAFFING_PARTIAL => 1, Duty::STAFFING_COMPLETE => 1],
			DutyLib::getSummary(DutyLib::getPlanning(DistributionLib::getByAmap($eStructure)))['staffing'],
			'le décor ne pose pas une date par état'
		);

		return [...$duties, $eVolunteerComplete];

	}

	private function customer(\structure\Structure $eStructure, string $firstName): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $eStructure,
			'user' => new \user\User()
		]);

		$fw = new \FailWatch();

		$eCustomer->build(['category', 'firstName', 'lastName', 'deliveryCountry', 'invoiceCountry'], [
			'category' => \selling\Customer::PRIVATE,
			'firstName' => $firstName,
			'lastName' => 'zzTest Filtre',
			'deliveryCountry' => $eStructure['legalCountry']['id'],
			'invoiceCountry' => $eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('adhérent '.$firstName.' refusé : '.json_encode($fw->get())));

		\selling\CustomerLib::create($eCustomer);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	private function signupCustomer(Duty $eDuty, \selling\Customer $eCustomer): Volunteer {

		$eVolunteer = VolunteerLib::getNew($eDuty);
		$eVolunteer['customer'] = $eCustomer;

		VolunteerLib::create($eVolunteer);

		return $eVolunteer;

	}

	/** Ce que la page prépare sous une adresse donnée. */
	private function screenData(\structure\Structure $eStructure, mixed $filter): \stdClass {

		$action = $this->executePageAction('ferme/'.$eStructure['id'].'/permanences', ['filter' => $filter], 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'la page ne rend pas de vue sous le filtre '.json_encode($filter).' : '.($action === NULL ? 'aucune action' : $action::class));

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	private function dutyScreen(\stdClass $data): \Dom\HTMLDocument {
		return $this->document(new DutyUi()->getScreen($data->eStructure, $data->eConfiguration, $data->cDistribution, $data->columns, $data->summary, $data->filter, $data->seasonMissing, $data->hasDistribution, $data->seasonCreate));
	}

	/** Ce qu'un panneau ouvert en GET prépare. */
	private function panelData(string $path, array $get): \stdClass {

		$action = $this->executePageAction($path, $get, 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'le panneau '.$path.' ne s\'ouvre pas : '.($action === NULL ? 'aucune action' : $action::class));

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	private function panel(\Panel $panel): \Dom\HTMLDocument {
		return $this->document($panel->body.$panel->footer);
	}

	/**
	 * Les instructions d'une réponse, par sélecteur et méthode, chacune avec ses arguments, comme
	 * `NoteTest::getInstructions()` les lit : la vue est rejouée sur un gabarit ajax neuf.
	 *
	 * @return array<string, array>
	 */
	private function gesture(string $path, array $post): array {

		$action = $this->executePageAction($path, $post);

		$this->assertTrue($action instanceof \ViewAction, 'le geste '.$path.' ne répond pas : '.($action === NULL ? 'aucune action' : $action::class));

		[$request, $name] = explode(':', $path);

		$view = $this->getView($request, $name);
		$template = new \AjaxTemplate();
		$template->setData(new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action));

		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $template->getData(), $template);

		$instructions = [];

		foreach($template->formatInstructions() as $export) {

			if($export[0] === 'js') {
				continue;
			}

			[, $selector, $calls] = $export;

			foreach($calls as $call) {
				$instructions[$selector.' '.$call[0]] = $call[1] ?? [];
			}

		}

		return $instructions;

	}

	private function document(string $html): \Dom\HTMLDocument {
		return \Dom\HTMLDocument::createFromString('<!doctype html><html><body>'.$html.'</body></html>', LIBXML_NOERROR);
	}

	/** Le chiffre choisi par la ligne, celui qui mène à la grille entière, NULL quand aucun ne l'est. */
	private function selected(\Dom\HTMLDocument $document): ?string {

		$selected = array_values(array_filter(
			array_map(fn(\Dom\Element $node) => $node->getAttribute('href'), iterator_to_array($document->querySelectorAll('#amap-duty-figures a[href]'))),
			fn(string $href) => str_contains($href, 'filter=') === FALSE
		));

		$this->assertTrue(count($selected) <= 1, 'la ligne de chiffres marque plus d\'un chiffre');

		return $selected[0] ?? NULL;

	}

	private function planningFilter(\Dom\HTMLDocument $document): ?string {

		$node = $document->querySelector('#amap-duty-planning');

		$this->assertTrue($node !== NULL, 'la page ne rend pas le planning');

		return $node->hasAttribute('data-filter') ? $node->getAttribute('data-filter') : NULL;

	}

	/**
	 * Une valeur que l'énumération ne connaît pas rend la grille entière : rien n'est marqué, rien n'est
	 * caché, et rien ne lève. Un état que plus aucune date ne porte la rend aussi.
	 */
	public function testAValueOutsideTheEnumerationShowsTheWholeGrid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$summary = ['staffing' => [Duty::STAFFING_NONE => 2, Duty::STAFFING_PARTIAL => 1, Duty::STAFFING_COMPLETE => 0]];

		// « Sans erreur » se lit aussi aux avertissements : une clé inconnue lue dans le compte en lève un,
		// que la production rend en page d'erreur, quand la réponse serait la même sans lui.
		$warnings = [];

		set_error_handler(function(int $code, string $message) use (&$warnings): bool {
			$warnings[] = $message;
			return TRUE;
		}, E_WARNING);

		try {

			foreach([NULL, '', 'bogus', 'NONE', ' none', 'none ', '0', 'staffing', Duty::STAFFING_COMPLETE] as $filter) {
				$this->assertEquals(NULL, DutyLib::getFilter($filter, $summary), 'le filtre '.json_encode($filter).' ne retombe pas sur la grille entière');
			}

		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $warnings, 'un filtre hors énumération lève un avertissement');

		$this->assertEquals([Duty::STAFFING_NONE, Duty::STAFFING_PARTIAL], [DutyLib::getFilter(Duty::STAFFING_NONE, $summary), DutyLib::getFilter(Duty::STAFFING_PARTIAL, $summary)], 'un état que des dates portent ne filtre pas');

		$eStructure = $this->amap();
		[$eDutyNone] = $this->planning($eStructure);

		foreach(['bogus', 'NONE', '', [Duty::STAFFING_NONE], ['filter' => 'none']] as $filter) {

			$data = $this->screenData($eStructure, $filter);
			$document = $this->dutyScreen($data);

			$this->assertEquals([NULL, NULL, NULL], [$data->filter, $this->planningFilter($document), $this->selected($document)], 'l\'adresse au filtre '.json_encode($filter).' ne rend pas la grille entière');

		}

		$this->assertEquals(NULL, $this->panelData('amap/duty:update', ['id' => $eDutyNone['id'], 'filter' => 'bogus'])->filter, 'le panneau d\'un poste garde un filtre qu\'il ne connaît pas');
		$this->assertEquals(NULL, $this->panelData('amap/duty:update', ['id' => $eDutyNone['id'], 'filter' => [Duty::STAFFING_NONE]])->filter, 'le panneau d\'un poste garde un filtre posté en tableau');

		$instructions = $this->gesture('amap/duty:doUpdate', ['id' => $eDutyNone['id'], 'name' => 'zzTest Paniers', 'places' => 2, 'filter' => 'bogus']);

		$this->assertEquals(NULL, $this->planningFilter($this->document($instructions['#amap-duty-planning outerHtml'][0])), 'le geste qui reposte un filtre inconnu ne rend pas la grille entière');

		$instructions = $this->gesture('amap/duty:doUpdate', ['id' => $eDutyNone['id'], 'name' => 'zzTest Paniers', 'places' => 2, 'filter' => [Duty::STAFFING_NONE]]);

		$this->assertEquals(NULL, $this->planningFilter($this->document($instructions['#amap-duty-planning outerHtml'][0])), 'le geste qui reposte un filtre en tableau ne rend pas la grille entière');

	}

	/**
	 * Chaque chiffre est un lien vers la grille réduite à son état, qui garde le défilement ; le chiffre
	 * choisi est marqué par le serveur et mène à la grille entière.
	 */
	public function testEveryFigureIsALinkMarkedByTheServer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$this->planning($eStructure);

		$links = function(\Dom\HTMLDocument $document): array {

			$links = [];

			foreach($document->querySelectorAll('#amap-duty-figures a[href]') as $node) {
				$links[] = [$node->getAttribute('href'), $node->hasAttribute('data-ajax-keep-scroll')];
			}

			return $links;

		};

		$document = $this->dutyScreen($this->screenData($eStructure, NULL));

		$this->assertEquals([
			[DutyUi::urlList($eStructure, Duty::STAFFING_NONE), TRUE],
			[DutyUi::urlList($eStructure, Duty::STAFFING_PARTIAL), TRUE],
			[DutyUi::urlList($eStructure, Duty::STAFFING_COMPLETE), TRUE]
		], $links($document), 'chaque chiffre de la grille entière ne mène pas à son état en gardant le défilement');

		$this->assertEquals([NULL, NULL], [$this->selected($document), $this->planningFilter($document)], 'la grille entière marque un chiffre ou se filtre');

		$document = $this->dutyScreen($this->screenData($eStructure, Duty::STAFFING_PARTIAL));

		$this->assertEquals([
			[DutyUi::urlList($eStructure, Duty::STAFFING_NONE), TRUE],
			[DutyUi::urlList($eStructure), TRUE],
			[DutyUi::urlList($eStructure, Duty::STAFFING_COMPLETE), TRUE]
		], $links($document), 'le chiffre choisi ne mène pas à la grille entière, ou les autres pas à leur état');

		$this->assertEquals([DutyUi::urlList($eStructure), Duty::STAFFING_PARTIAL], [$this->selected($document), $this->planningFilter($document)], 'le serveur ne marque pas le chiffre choisi, ou ne filtre pas le planning');

	}

	/**
	 * Chaque lien de la grille qui ouvre un panneau porte le filtre, et chaque panneau le reposte : par
	 * son formulaire, et par ses gestes sans formulaire.
	 */
	public function testTheGridAndItsPanelsCarryTheFilter(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		[$eDutyNone, $eDutyPartial] = $this->planning($eStructure);

		$document = $this->dutyScreen($this->screenData($eStructure, Duty::STAFFING_PARTIAL));

		$opened = [];

		foreach($document->querySelectorAll('#amap-duty-planning a[href*="/amap/duty:"], #amap-duty-planning a[href*="/amap/volunteer:"]') as $node) {
			$opened[] = $node->getAttribute('href');
		}

		$this->assertTrue(
			in_array(DutyUi::urlCreate($eDutyNone['distribution'], Duty::STAFFING_PARTIAL), $opened, TRUE) and
			in_array(DutyUi::urlUpdate($eDutyNone, Duty::STAFFING_PARTIAL), $opened, TRUE) and
			in_array(VolunteerUi::urlCreate($eDutyNone, 'duty', Duty::STAFFING_PARTIAL), $opened, TRUE),
			'la grille n\'ouvre pas l\'ajout, la correction et l\'inscription sous le filtre : '.implode(', ', $opened)
		);

		$this->assertEquals([], array_filter($opened, fn(string $url) => str_ends_with($url, '&filter='.Duty::STAFFING_PARTIAL) === FALSE), 'un lien de la grille ouvre son panneau sans le filtre');

		$hidden = fn(\Dom\HTMLDocument $panel) => $panel->querySelector('input[type="hidden"][name="filter"]')?->getAttribute('value');
		$posted = fn(\Dom\HTMLDocument $panel, string $action) => array_map(fn(\Dom\Element $node) => $node->getAttribute('post-filter'), iterator_to_array($panel->querySelectorAll('a[data-ajax="'.$action.'"]')));

		$data = $this->panelData('amap/duty:create', ['distribution' => $eDutyNone['distribution']['id'], 'filter' => Duty::STAFFING_PARTIAL]);
		$this->assertEquals(Duty::STAFFING_PARTIAL, $hidden($this->panel(new DutyUi()->create($data->e, $data->filter))), 'le panneau d\'ajout ne reposte pas le filtre');

		$data = $this->panelData('amap/duty:update', ['id' => $eDutyNone['id'], 'filter' => Duty::STAFFING_PARTIAL]);
		$panel = $this->panel(new DutyUi()->update($data->e, $data->filter));
		$this->assertEquals([Duty::STAFFING_PARTIAL, [Duty::STAFFING_PARTIAL]], [$hidden($panel), $posted($panel, '/amap/duty:doDelete')], 'le panneau d\'un poste ne reposte pas le filtre, par son formulaire ou par son retrait');

		$data = $this->panelData('amap/duty:update', ['id' => $eDutyPartial['id'], 'filter' => Duty::STAFFING_PARTIAL]);
		$panel = $this->panel(new DutyUi()->update($data->e, $data->filter));
		$this->assertEquals([Duty::STAFFING_PARTIAL], $posted($panel, '/amap/volunteer:doDelete'), 'la désinscription depuis le panneau d\'un poste ne reposte pas le filtre');

		$this->customer($eStructure, 'Anatole');

		$data = $this->panelData('amap/volunteer:create', ['duty' => $eDutyNone['id'], 'origin' => 'duty', 'filter' => Duty::STAFFING_PARTIAL]);
		$panel = $this->panel(new VolunteerUi()->create($data->e, $data->cCustomer, $data->dutiesRequired, $data->filter));
		$registrables = $posted($panel, '/amap/volunteer:doCreate');

		$this->assertEquals(Duty::STAFFING_PARTIAL, $hidden($panel), 'le panneau d\'inscription ne reposte pas le filtre par son formulaire');
		$this->assertTrue($registrables !== [] and array_unique($registrables) === [Duty::STAFFING_PARTIAL], 'le raccourci « Inscrire » ne reposte pas le filtre : '.json_encode($registrables));

		$data = $this->panelData('amap/volunteer:create', ['duty' => $eDutyNone['id'], 'origin' => 'duty']);
		$panel = $this->panel(new VolunteerUi()->create($data->e, $data->cCustomer, $data->dutiesRequired, $data->filter));

		$this->assertEquals([NULL, [NULL]], [$hidden($panel), array_unique($posted($panel, '/amap/volunteer:doCreate'))], 'sans filtre, le panneau en reposte un');

	}

	/**
	 * Les quatre réponses qui redessinent reviennent sous le filtre reposté. Un geste qui vide l'état
	 * filtré lève le filtre : le planning revient entier, ses liens sans le filtre tombé.
	 */
	public function testTheFourAnswersKeepTheFilter(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		[$eDutyNone, $eDutyPartial, $eDutyComplete, $eVolunteerComplete] = $this->planning($eStructure);

		$planning = function(array $instructions): array {
			$document = $this->document($instructions['#amap-duty-planning outerHtml'][0]);
			return [$this->planningFilter($document), $this->selected($document)];
		};

		$filtered = [Duty::STAFFING_PARTIAL, DutyUi::urlList($eStructure)];

		$this->assertEquals($filtered, $planning($this->gesture('amap/duty:doCreate', ['distribution' => $eDutyPartial['distribution']['id'], 'name' => 'zzTest Accueil', 'places' => 1, 'filter' => Duty::STAFFING_PARTIAL])), 'l\'ajout d\'un poste ne revient pas sous le filtre');

		$this->assertEquals($filtered, $planning($this->gesture('amap/duty:doUpdate', ['id' => $eDutyPartial['id'], 'name' => 'zzTest Paniers', 'places' => 3, 'filter' => Duty::STAFFING_PARTIAL])), 'la correction d\'un poste ne revient pas sous le filtre');

		$this->assertEquals($filtered, $planning($this->gesture('amap/duty:doDelete', ['id' => $eDutyNone['id'], 'filter' => Duty::STAFFING_PARTIAL])), 'le retrait d\'un poste ne revient pas sous le filtre');

		$this->assertEquals([NULL, NULL], $planning($this->gesture('amap/duty:doUpdate', ['id' => $eDutyPartial['id'], 'name' => 'zzTest Paniers', 'places' => 3])), 'un geste sans filtre revient filtré');

		// L'inscription sur la date complète, qui reste complète : le filtre tient.
		$eDutyComplete['places'] = 2;
		DutyLib::update($eDutyComplete, ['places']);

		$instructions = $this->gesture('amap/volunteer:doCreate', ['duty' => $eDutyComplete['id'], 'customer' => $this->customer($eStructure, 'Maëlle')['id'], 'origin' => 'duty', 'filter' => Duty::STAFFING_COMPLETE]);

		$this->assertEquals(DutyUi::urlList($eStructure), $this->selected($this->document($instructions['#amap-duty-figures outerHtml'][0])), 'l\'inscription ne revient pas sous le filtre');
		$this->assertFalse(array_key_exists('#amap-duty-planning outerHtml', $instructions), 'l\'inscription lève un filtre que des dates portent encore');

		// La désinscription qui vide le seul état complet : le filtre tombe, et le planning revient
		// entier, sans un lien qui le reposterait.
		$instructions = $this->gesture('amap/volunteer:doDelete', ['id' => $eVolunteerComplete['id'], 'origin' => 'duty', 'filter' => Duty::STAFFING_COMPLETE]);

		$redrawn = array_key_exists('#amap-duty-planning outerHtml', $instructions);

		$this->assertTrue($redrawn, 'le planning n\'est pas rendu entier quand le filtre tombe');

		if($redrawn === FALSE) {
			return;
		}

		$document = $this->document($instructions['#amap-duty-planning outerHtml'][0]);

		$this->assertEquals([NULL, NULL], [$this->planningFilter($document), $this->selected($document)], 'le planning reste filtré sur un état que plus aucune date ne porte');

		$stale = [];

		foreach($document->querySelectorAll('#amap-duty-dates a') as $node) {
			if(str_contains($node->getAttribute('href') ?? '', 'filter=') or $node->hasAttribute('post-filter')) {
				$stale[] = $node->getAttribute('href') ?? $node->getAttribute('data-ajax');
			}
		}

		$this->assertEquals([], $stale, 'un lien du planning garde le filtre tombé');

		// Le geste suivant part du lien « Inscrire quelqu'un » du planning rendu entier, et poste ce que
		// ce lien porte : l'état complet revient, et aucun chiffre ne se marque.
		$link = $document->querySelector('#amap-duty-dates a[href^="'.VolunteerUi::urlCreate($eDutyComplete, 'duty').'"]');

		$this->assertTrue($link !== NULL, 'le planning rendu entier n\'offre pas l\'inscription sur le poste');

		if($link === NULL) {
			return;
		}

		$get = [];
		parse_str(parse_url($link->getAttribute('href'), PHP_URL_QUERY), $get);

		$instructions = $this->gesture('amap/volunteer:doCreate', array_intersect_key($get, ['origin' => TRUE, 'filter' => TRUE]) + ['duty' => $eDutyComplete['id'], 'customer' => $this->customer($eStructure, 'Louise')['id']]);

		$this->assertEquals(NULL, $this->selected($this->document($instructions['#amap-duty-figures outerHtml'][0])), 'le geste parti du planning rendu entier marque un chiffre');

	}

}
?>
