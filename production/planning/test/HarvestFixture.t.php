<?php
namespace planning;

/**
 * Le décor des tests de l'écran des récoltes, et de celui des interventions (L5a) : celui de `series`,
 * à une heure figée pour que la colonne d'aujourd'hui existe, un membre qui a le planning entier, et
 * les routes des pages exécutées par le routeur avec leur vue.
 *
 * L'exécution d'une route reprend la forme de `\entry\EntryFixtureTest::executePageAction()` : le
 * package doit pouvoir partir seul, sans le décor du champ de saisie.
 */
abstract class HarvestFixtureTest extends \series\SeriesFixtureTest {

	/**
	 * Les vues de chaque fichier de vue, par `package/fichier` (`runView()`).
	 */
	private static array $views = [];

	/**
	 * La durée qu'un champ par pas (`DurationUi::getStepped()`) dit dans sa case, dont les chiffres se lisent en
	 * heures (130 vaut 1 h 30), écrite « 1h30 », `NULL` sans champ.
	 */
	protected function readStepped(?\Dom\Element $field): ?string {

		if($field === NULL) {
			return NULL;
		}

		$digits = (int)($field->querySelector('.planning-duration-step-field input')?->getAttribute('value') ?? '0');
		$minutes = intdiv($digits, 100) * 60 + $digits % 100;

		return intdiv($minutes, 60).'h'.sprintf('%02d', $minutes % 60);

	}

	/**
	 * Le temps d'une intervention se saisit partout dans la fenêtre des pas (R-Retours-0810, 212), jamais dans
	 * les ronds des heures et des minutes, que seule « Journée » garde : le champ par pas, puis « Enregistrer »
	 * et la croix. `$tile` dit la fenêtre qu'une tuile ouvre ; sans tuile, la bulle de la Semaine et la carte
	 * du Jour la portent toujours ouverte. `$spent` dit un temps passé, dont la valeur prend la marque du point 12,
	 * un temps prévu n'en prenant pas.
	 */
	protected function checkStepWindow(?\Dom\Element $root, string $case, bool $tile, bool $spent): void {

		if($this->assertTrue($root !== NULL, $case.' : l\'écran ne porte pas la saisie du temps') === FALSE) {
			return;
		}

		$this->assertTrue($root->querySelector('.planning-duration, [data-planning-time-hour], [data-planning-time-minute]') === NULL, $case.' : le temps se saisit encore dans les ronds des heures et des minutes');

		$window = $root->querySelector('.planning-duration-step-window');

		if($this->assertTrue($window !== NULL, $case.' : le temps ne se saisit pas dans la fenêtre des pas') === FALSE) {
			return;
		}

		$field = $window->querySelector('.planning-duration-step');

		if($this->assertTrue($field !== NULL, $case.' : la fenêtre ne porte pas le champ par pas') === FALSE) {
			return;
		}

		$this->assertTrue($window->querySelector('.planning-duration-step-foot > [data-planning-duration-step-save] + [data-planning-duration-step-close]') !== NULL, $case.' : la fenêtre ne se clôt pas par « Enregistrer » puis la croix');
		$this->assertEquals($tile, $window->previousElementSibling?->matches('.planning-duration-step-tile') === TRUE, $case.' : '.($tile ? 'la fenêtre ne suit pas sa tuile' : 'la fenêtre ouverte d\'office suit une tuile'));
		$this->assertEquals($tile === FALSE, ($window->classList->contains('planning-duration-step-bare') and $window->classList->contains('is-open')),$case.' : '.($tile ? 'la fenêtre derrière une tuile s\'ouvre d\'office' : 'la fenêtre sans tuile ne s\'ouvre pas d\'office'));
		$this->assertEquals($spent === FALSE, $field->classList->contains('planning-duration-step-expected'), $case.' : '.($spent ? 'le temps passé se lit comme un temps prévu' : 'le temps prévu prend la marque du temps passé'));

	}

	public function setUp(): void {

		parent::setUp();

		// Jeudi de la semaine 39, par la semaine et non par une date du calendrier, dont le jour change
		// avec l'année : trois jours passés, aujourd'hui, trois jours à venir.
		$this->setClock(week_date_day($this->getSeason().'-W39', 4).' 10:00:00');

		$this->forgetAccountingYear();

		// Le membre en cache survit au `rollBack()` du test précédent, et `setView()` n'écrit pas une valeur
		// égale à celle du cache : sans ce vidage, une préférence que la base porte autrement resterait celle
		// de la base.
		\structure\MemberLib::clearCache();

		// « Masquer ce qui est fait » est une préférence du membre, qui survit d'un test à l'autre : chaque
		// test part de l'écran entier et pose le masque lui-même.
		$this->setHideDone(FALSE);

		// L'ordre des blocs de la Semaine (L5e) aussi : un `doOrder` le pose sur le membre en cache, que la
		// transaction défaite ne remet pas, et chaque test part de l'ordre alphabétique.
		\structure\MemberLib::setView('viewPlanningOrder', \structure\StructureLib::getById($this->eStructure['id']), NULL);

		// La densité et la couleur (R-Personnalisation) de même.
		\structure\MemberLib::setView('viewPlanningDensity', \structure\StructureLib::getById($this->eStructure['id']), \structure\Member::NORMAL);
		\structure\MemberLib::setView('viewPlanningColor', \structure\StructureLib::getById($this->eStructure['id']), FALSE);

		// Les ventes à venir et le stock de l'écran Récoltes (R-Ventes) de même.
		\structure\MemberLib::setView('viewPlanningSalesDays', \structure\StructureLib::getById($this->eStructure['id']), 7);
		\structure\MemberLib::setView('viewPlanningSales', \structure\StructureLib::getById($this->eStructure['id']), FALSE);
		\structure\MemberLib::setView('viewPlanningStock', \structure\StructureLib::getById($this->eStructure['id']), FALSE);

		// La saisie des Récoltes de même : chaque test part de la saisie par série, et demande lui-même celle par espèce.
		\structure\MemberLib::setView('viewPlanningHarvestEntry', \structure\StructureLib::getById($this->eStructure['id']), \structure\Member::SERIES);

		// Le pense-bête (R-PenseBete) de même.
		\structure\MemberLib::setView('viewPlanningReminders', \structure\StructureLib::getById($this->eStructure['id']), FALSE);

		// « Uniquement assigné à moi » de la fiche de temps (retour 251) de même.
		\structure\MemberLib::setView('viewPlanningMine', \structure\StructureLib::getById($this->eStructure['id']), FALSE);

		// L'affichage de la Semaine (CW) de même : chaque test part des cartes, et demande la grille lui-même.
		\structure\MemberLib::setView('viewPlanningWeek', \structure\StructureLib::getById($this->eStructure['id']), \structure\Member::CARDS);

	}

	/**
	 * L'exercice regardé se retient par utilisateur en redis, hors de la transaction du test : celui que
	 * le compte a choisi en naviguant dans la dev changerait l'écran rendu. L'oubli ramène la page sur le
	 * premier exercice de la structure.
	 */
	protected function forgetAccountingYear(): void {

		\structure\MemberLib::setViewCached('viewAccountingYear', \structure\StructureLib::getById($this->eStructure['id']), new \financialYear\FinancialYear());

	}

	/**
	 * Un commentaire de la personne connectée sur une intervention, à une heure du jour du décor : l'ordre
	 * des commentaires est celui de leur création (`createdAt`), que l'horloge figée rendrait égale. L'heure
	 * du décor revient ensuite.
	 */
	protected function createComment(\series\Task $eTask, string $text, string $hour): \series\Comment {

		$this->setClock(\Clock::date().' '.$hour);

		// Sans `build()` : il vérifierait la longueur du texte (1 à 250) et que l'intervention est à la structure
		// (`task.owned`), deux choses que le décor pose lui-même, chaque texte court sur une intervention qu'il a créée.
		$eComment = new \series\Comment([
			'task' => $eTask,
			'text' => $text,
		]);

		\series\CommentLib::create($eComment);

		$this->setClock(\Clock::date().' 10:00:00');

		return $eComment;

	}

	/**
	 * L'espèce des produits et des cultures des ventes à venir (R-Ventes), une seule par méthode : deux
	 * séries la partagent.
	 */
	protected function getPlantSales(): \plant\Plant {

		return $this->once('plantSales', fn() => $this->createPlant());

	}

	protected function getUnit(string $fqn): \product\Unit {

		return \product\UnitLib::getOneByStructure($this->eStructure, $fqn);

	}

	/**
	 * Un stock de l'espèce, dans l'unité de la saisie, rattaché à une autre structure : `getCompatibleProducts()`
	 * lit les stocks par l'espèce et l'unité, et seul `HarvestStockLib::build()` le refuse par sa structure.
	 */
	protected function createProductOther(\plant\Plant $ePlant): \product\Product {

		$eProduct = $this->createProduct('Stock d\'une autre structure', $this->getUnit(\series\Task::KG), 10.0, ePlant: $ePlant);

		// Écrit en direct : `build()` refuserait l'espèce d'une structure dont le produit n'est pas, et c'est
		// justement ce produit-là que le cas éprouve.
		\product\Product::model()->update($eProduct, ['structure' => \structure\FixtureLib::F2]);

		return \product\ProductLib::getById($eProduct['id']);

	}

	/**
	 * Un produit de l'espèce du cas, ou de `$ePlant`, vendable aux particuliers, construit à la main comme le fait
	 * `CatalogFixtureTest::createProduct()`, puis son stock. `$stock` à NULL laisse le suivi éteint, sauf
	 * quand `$stockStatus` le demande.
	 */
	protected function createProduct(string $name, \product\Unit $eUnit, ?float $stock = NULL, ?string $stockStatus = NULL, \plant\Plant $ePlant = new \plant\Plant()): \product\Product {

		$eProduct = new \product\Product([
			'structure' => $this->eStructure,
			'status' => \product\Product::ACTIVE,
			'profile' => \product\Product::PLANT,
			'distribution' => \product\Product::PRODUCTION,
			'name' => $name.' '.uniqid(),
			'unit' => $eUnit,
			'plant' => $ePlant->notEmpty() ? $ePlant : $this->getPlantSales(),
			'variety' => NULL,
			'vat' => $this->getVat(),
			'organic' => \product\Product::NO,
			'qualities' => new \Set(),
			'private' => TRUE,
			'privatePrice' => 3.0,
			'privateStep' => NULL,
			'pro' => FALSE,
			'proPrice' => NULL,
			'proPackaging' => NULL,
		]);

		\product\ProductLib::create($eProduct);

		if($stock !== NULL or $stockStatus !== NULL) {

			// Sans `StockLib::enable()` ni `set()` : ils écrivent un mouvement et sa date, que rien ici ne lit.
			// Le cas veut exactement le couple `stockStatus` et `stock`, y compris le suivi actif sans quantité.
			\product\Product::model()->update($eProduct, [
				'stockStatus' => $stockStatus ?? \product\Product::ACTIVE,
				'stock' => $stock,
			]);

		}

		return \product\ProductLib::getById($eProduct['id']);

	}

	protected function getVat(): int {

		return (int)array_search(5.5, \product\ProductSetting::getVatRates($this->eStructure));

	}

	protected function getCustomer(): \selling\Customer {

		return $this->once('customer', function() {

			$eCustomer = new \selling\Customer([
				'structure' => $this->eStructure,
				'type' => \selling\Customer::PRIVATE,
				'destination' => \selling\Customer::COLLECTIVE,
				'name' => 'Client du décor '.uniqid(),
				'email' => 'harvest-sales-'.uniqid().'@example.org',
				'invoiceCountry' => \user\CountryLib::getByCode('FR'),
				'deliveryCountry' => \user\CountryLib::getByCode('FR'),
			]);

			\selling\CustomerLib::create($eCustomer);

			return \selling\CustomerLib::getById($eCustomer['id']);

		});

	}

	/**
	 * Une vente du client du décor, livrée dans `$days` jours, avec une ligne de `$number` du produit, comme
	 * `CatalogFixtureTest::createSale()` et `createItem()` les posent.
	 */
	protected function createSaleWith(\product\Product $eProduct, float $number, int $days, string $status = \selling\Sale::CONFIRMED, string $profile = \selling\Sale::SALE): void {

		$eCustomer = $this->getCustomer();

		$eSale = new \selling\Sale([
			'structure' => $this->eStructure,
			'profile' => \selling\Sale::SALE,
			'customer' => $eCustomer,
			'type' => $eCustomer['type'],
			'taxes' => \selling\Sale::INCLUDING,
			'preparationStatus' => \selling\Sale::CONFIRMED,
			'deliveredAt' => date('Y-m-d', \Clock::shift('+'.$days.' days')),
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
			'shopPoint' => new \shop\Point(),
			'discountPercent' => 0,
			'discountValue' => 0,
		]);

		\selling\SaleLib::fillVat($eSale);
		\selling\SaleLib::create($eSale);

		$eSale = \selling\SaleLib::getById($eSale['id']);

		$input = [];

		foreach([
			'product' => $eProduct['id'],
			'nature' => \selling\Item::GOOD,
			'organic' => \product\Product::NO,
			'qualities' => [],
			'name' => $eProduct['name'],
			'packaging' => '',
			'locked' => \selling\Item::PRICE,
			'unit' => '',
			'unitPrice' => 3.0,
			'unitPriceDiscount' => '',
			'number' => $number,
			'price' => '',
			'vatRate' => \product\ProductSetting::getVatRate($this->eStructure, $this->getVat()),
		] as $property => $value) {
			$input[$property][0] = $value;
		}

		$fw = new \FailWatch();
		$cItem = \selling\ItemLib::buildFromInput($eSale, $input, TRUE);
		$this->assertTrue($fw->ok(), 'article de la vente refusé : '.json_encode($fw->get()));

		\selling\ItemLib::createCollection($eSale, $cItem);

		if($status !== \selling\Sale::CONFIRMED) {

			// Sans `SaleLib::updatePreparationStatus()` : l'annulation remet les articles en stock et en journal,
			// que rien ici ne lit. Seul compte le statut que `getForComingDays()` filtre, sur la vente et ses lignes.
			\selling\Sale::model()->update($eSale, ['preparationStatus' => $status]);
			\selling\Item::model()->whereSale($eSale)->update(['status' => $status]);

		}

		if($profile !== \selling\Sale::SALE) {

			// Un marché ouvert puis clôturé par la caisse porterait ses tickets, que `getForComingDays()` ne lit pas :
			// seul compte le profil de la vente et de ses lignes, que `build()` ne laisse pas changer.
			\selling\Sale::model()->update($eSale, ['profile' => $profile]);
			\selling\Item::model()->whereSale($eSale)->update(['profile' => $profile]);

		}

	}

	/**
	 * Pose « Masquer ce qui est fait » pour le membre connecté, en base et sur le membre que les pages
	 * relisent (`MemberLib::getOnline()`), sans vider ce cache, qui porte aussi l'exercice posé au
	 * `setUp()`.
	 */
	protected function setHideDone(bool $hide): void {

		\structure\MemberLib::setView('viewPlanningHideDone', \structure\StructureLib::getById($this->eStructure['id']), $hide);

	}

	/**
	 * Le premier membre par nom du décor `series` peut ne pas voir le planning : l'écran se rend et
	 * s'écrit pour un membre qui a le planning entier.
	 */
	protected function getMember(): \user\User {

		return $this->once('member', function() {

			foreach(\structure\MemberLib::getByStructure($this->eStructure, index: NULL) as $eMember) {

				if($eMember['role']->notEmpty() and $eMember->isRole('planning', \structure\Role::FULL)) {
					return $eMember['user'];
				}

			}

			$this->assertFail('la structure '.static::STRUCTURE.' n\'a aucun membre avec le planning complet');

			return new \user\User();

		});

	}

	/**
	 * La durée de la personne connectée, telle que la saisie détaillée du pavé et « Nouvelle récolte » la postent à
	 * `doHarvest` : une durée par personne, sous `time[<user>]` (R-Retours-0810, 224).
	 */
	protected function getTimeInput(string $time): array {

		return [$this->getMember()['id'] => $time];

	}

	/**
	 * Bruno, au planning limité sur F1 : le rôle du décor n'a pas de `fqn` et son nom est traduit, le
	 * compte se lit donc par son courriel (`\structure\FixtureLib`).
	 */
	protected function getMemberPlanning(): \user\User {

		return $this->once('memberPlanning', function() {

			$eUser = \user\User::model()
				->select(\user\User::getSelection())
				->whereEmail('decor.f1.planning@example.org')
				->get();

			if($eUser->empty()) {
				throw new \Exception('Compte decor.f1.planning@example.org introuvable : monte le décor par dev/test package=structure file=Fixture');
			}

			return $eUser;

		});

	}

	/**
	 * Une personne présente depuis le début de la saison, dans la transaction du test : le temps d'une équipe
	 * ne propose que les personnes présentes dans la semaine (`TimeTeamLib::getUsersForWeek()`, retour 254).
	 * Un cas qui a besoin d'une présence ouverte un jour donné le passe (`$from`).
	 */
	protected function addPresence(\user\User $eUser, ?string $from = NULL): void {

		// Une présence n'est posée qu'à une personne de l'équipe (`Presence::user.teammate`). Sans `build()` : la
		// personne vient du décor ou du cas, déjà rattachée à la structure, seul contrôle de l'étape `member`.
		if(\hr\TeammateLib::isTeammate($this->eStructure, $eUser) === FALSE) {
			\hr\TeammateLib::create(new \hr\Teammate([
				'structure' => $this->eStructure,
				'user' => $eUser
			]));
		}

		// Sans `build()`, qui vérifierait les dates d'un formulaire : le décor veut une présence ouverte depuis
		// le début de la saison, quelle que soit la semaine où le test se place, ou depuis le jour que le cas donne.
		\hr\PresenceLib::create(new \hr\Presence([
			'structure' => $this->eStructure,
			'user' => $eUser,
			'from' => $from ?? $this->getSeason().'-01-01',
			'to' => NULL,
		]));

	}

	/**
	 * Toute l'équipe dont le temps peut s'écrire présente, pour les cas qui éprouvent le temps de plusieurs
	 * personnes et non la règle de présence (`TimeTeamTest`).
	 */
	protected function addPresenceTeam(): void {

		foreach(TimeTeamLib::getUsers($this->eStructure) as $eUser) {
			$this->addPresence($eUser);
		}

	}

	/**
	 * La saisie rapide du membre connecté. L'écran ne la lit plus depuis le 2026-11-30 (la saisie rapide est celle
	 * de l'écran par série) : les cas qui la posent encore éprouvent deux fois la même forme, jusqu'au retrait de
	 * la colonne, qui emporte ce réglage et ses `$quick`.
	 */
	protected function setQuick(bool $quick): void {
		\structure\MemberLib::setView('viewPlanningHarvestQuick', \structure\StructureLib::getById($this->eStructure['id']), $quick);
	}

	/**
	 * La page entière d'une semaine, la courante par défaut, sur le jour ouvert en arrivant ou sur `$open`,
	 * et les données qu'elle a préparées pour sa vue. `$quick` est la saisie rapide du membre, une préférence
	 * qu'aucune adresse ne porte : elle s'écrit sur lui avant la page, comme son interrupteur le ferait, et
	 * `$sales` de même pour les ventes à venir et le stock (V47), deux préférences depuis le 2026-12-08.
	 */
	protected function render(bool $quick = FALSE, ?string $week = NULL, ?string $open = NULL, bool $sales = FALSE): array {

		$this->setQuick($quick);
		\structure\MemberLib::setView('viewPlanningSales', \structure\StructureLib::getById($this->eStructure['id']), $sales);
		// Les ventes et le stock s'allument chacun à part depuis le 2026-12-08 : `$sales` allume les deux
		\structure\MemberLib::setView('viewPlanningStock', \structure\StructureLib::getById($this->eStructure['id']), $sales);

		$input = array_filter(['open' => $open], fn($value) => $value !== NULL);

		$action = $this->executePage('ferme/'.$this->eStructure['id'].'/planning/recoltes/'.($week ?? \Clock::week()), $input, 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'l\'écran des récoltes ne se rend pas');

		[$data, $template, $html] = $this->runView('harvestWeek', $action);

		return [
			\Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR),
			$data
		];

	}

	/**
	 * La page des interventions d'une semaine (`page/taskWeek.p.php`, L5a), la courante par défaut, et les
	 * données qu'elle a préparées pour sa vue. `$unplanned`
	 * est l'état que le client réémet une fois « Non planifié » ouvert, `$folded` les zones qu'il a
	 * repliées (L8).
	 */
	protected function renderTasks(?string $week = NULL, bool $unplanned = FALSE, string $folded = ''): array {

		$input = array_filter(['unplanned' => $unplanned ? '1' : NULL, 'folded' => $folded], fn($value) => $value !== NULL and $value !== '');

		$action = $this->executePage('ferme/'.$this->eStructure['id'].'/planning/semaine/'.($week ?? \Clock::week()), $input, 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'l\'écran des interventions ne se rend pas');

		[$data, $template, $html] = $this->runView('taskWeek', $action, 'taskWeek');

		return [
			\Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR),
			$data
		];

	}

	/**
	 * Les cases d'une ligne de la grille de la Semaine, dans l'ordre de ses colonnes. L'enveloppe d'« Affecté à »
	 * et de « Prévu » (`TaskWeekGridUi::getRow()`) n'est pas une case, ses enfants le sont.
	 */
	protected function getGridCells(\Dom\Element $row): array {

		$cells = [];

		for($child = $row->firstElementChild; $child !== NULL; $child = $child->nextElementSibling) {

			if($child->classList->contains('planning-grid-assign')) {
				array_push($cells, ...$this->getGridCells($child));
			} else {
				$cells[] = $child;
			}

		}

		return $cells;

	}

	/**
	 * La page « Personnaliser le planning », la semaine courante par défaut, ses données et son en-tête, que
	 * la vue pose hors de l'écran (`mainTitle`). `$input` porte l'écran d'où on l'ouvre (`origin`).
	 */
	protected function renderCustomize(?string $week = NULL, array $input = []): array {

		$action = $this->executePage('ferme/'.$this->eStructure['id'].'/planning/personnaliser/'.($week ?? \Clock::week()), $input, 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'la page de personnalisation ne se rend pas');

		[$data, $template, $html] = $this->runView('customize', $action, 'taskWeek');

		return [
			\Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR),
			$data,
			$template->mainTitle
		];

	}

	/**
	 * Une catégorie de plus sur la structure, vide si la structure est à `WorkSetting::CATEGORIES_LIMIT`.
	 * La place se vérifie avant la création : le refus `limitReached` de `CategoryLib::create()` fait un
	 * `rollBack()`, qui viderait toute la pile des transactions, celle du test comprise.
	 */
	protected function createCategory(): \work\Category {

		$categories = \work\Category::model()
			->whereStructure($this->eStructure)
			->count();

		if($this->assertTrue($categories < \work\WorkSetting::CATEGORIES_LIMIT, 'la structure '.static::STRUCTURE.' a moins de '.\work\WorkSetting::CATEGORIES_LIMIT.' catégories, pour en créer une') === FALSE) {
			return new \work\Category();
		}

		$eCategory = new \work\Category([
			'structure' => $this->eStructure,
		]);

		$fw = new \FailWatch();

		$eCategory->build(\work\CategoryLib::getPropertiesCreate(), ['name' => 'Catégorie du décor '.uniqid()]);

		$fw->validate();

		\work\CategoryLib::create($eCategory);

		return $eCategory;

	}

	/** Une action de la structure, dans la seule catégorie donnée, de la couleur donnée ou sans couleur. */
	protected function createActionIn(\work\Category $eCategory, ?string $color = '#112233', ?string $name = NULL): \work\Action {

		$eAction = new \work\Action([
			'structure' => $this->eStructure,
		]);

		$fw = new \FailWatch();

		$eAction->build(\work\ActionLib::getPropertiesCreate(), [
			'name' => $name ?? 'Action du décor '.uniqid(),
			'categories' => [$eCategory['id']],
		] + (($color === NULL) ? [] : ['color' => $color]));

		$fw->validate();

		\work\ActionLib::create($eAction);

		return $eAction;

	}

	/**
	 * Une intervention à faire de l'action donnée, prévue dans la semaine donnée (celle du décor par défaut),
	 * sur la mise en culture quand la catégorie est celle des cultures et décrite hors d'elle. `createTask()`
	 * ne prend que les actions de la structure par leur `fqn`, qu'une action créée par le décor n'a pas.
	 */
	protected function createTaskIn(\work\Action $eAction, \work\Category $eCategory, ?string $week = NULL, ?string $date = NULL): \series\Task {

		$isCulture = $eCategory->is($this->getCategoryCulture());

		$eTask = new \series\Task([
			'structure' => $this->eStructure,
			'series' => $isCulture ? $this->getCultivation()['series'] : new \series\Series(),
			'cultivation' => $isCulture ? $this->getCultivation() : new \series\Cultivation(),
			'plant' => $isCulture ? $this->getCultivation()['plant'] : new \plant\Plant(),
			'action' => $eAction,
			'category' => $eCategory,
			'description' => $isCulture ? NULL : 'Intervention du décor',
			'status' => \series\Task::TODO,
			'plannedWeek' => $week ?? \Clock::week(),
			'plannedDate' => $date,
			'repeatMaster' => new \series\Repeat(),
		]);

		// Sans `build()`, qui vérifierait l'action et la semaine saisies : le décor les pose en clair et le
		// test ne poste rien.
		\series\TaskLib::create($eTask);

		return $eTask;

	}

	/**
	 * Le Jour des interventions (`page/taskDay.p.php`, L5c), la semaine courante par défaut, et les données
	 * qu'il a préparées pour sa vue.
	 */
	protected function renderTaskDay(?string $week = NULL): array {

		$action = $this->executePage('ferme/'.$this->eStructure['id'].'/planning/jour/'.($week ?? \Clock::week()), [], 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'le Jour des interventions ne se rend pas');

		[$data, $template, $html] = $this->runView('taskDay', $action, 'taskDay');

		return [
			\Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR),
			$data
		];

	}

	/**
	 * L'Année des interventions (`page/taskYear.p.php`, R-Annee), ouverte sur la semaine du décor par
	 * défaut, et les données qu'elle a préparées pour sa vue.
	 */
	protected function renderTaskYear(?string $week = NULL, array $input = []): array {

		$action = $this->executePage('ferme/'.$this->eStructure['id'].'/planning/annee/'.($week ?? \Clock::week()), $input, 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'l\'Année ne se rend pas') === FALSE) {
			return [\Dom\HTMLDocument::createEmpty(), new \stdClass()];
		}

		[$data, , $html] = $this->runView('taskYear', $action, 'taskYear');

		return [
			\Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR),
			$data
		];

	}

	/**
	 * Une route de l'Année, `weeks` ou un geste rendu par la vue `doTask` : ses données et ses
	 * instructions, ou l'action qu'elle a levée à la place d'une vue. La semaine de l'écran est celle du
	 * décor, et c'est aussi la semaine du geste quand le cas n'en donne pas.
	 */
	protected function callYear(string $route, array $input, string $method = 'POST'): array {

		$input += [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
		];

		if($method === 'POST') {
			$input += ['current' => \Clock::week()];
		}

		// « Quand » s'ouvre sur la semaine de l'écran : sans `when`, l'intervention part pour elle, comme du panneau tel qu'il s'ouvre.
		if($route === 'doCreate') {
			$input += ['when' => $input['week']];
		}

		// Le jeton que `PlanningTaskYear.load()` pose sur les colonnes qu'il charge.
		if($route === 'weeks') {
			$input += ['load' => '1'];
		}

		$action = $this->executePage('planning/taskYear:'.$route, $input, $method);

		if(($action instanceof \ViewAction) === FALSE) {
			return [NULL, [], $action];
		}

		[$data, $template] = $this->runView(str_starts_with($route, 'do') ? 'doTask' : $route, $action, 'taskYear');

		return [$data, $template->formatInstructions(), $action];

	}

	protected function getTimeDayPath(?string $week = NULL): string {
		return 'ferme/'.$this->eStructure['id'].'/planning/temps/'.($week ?? \Clock::week());
	}

	/**
	 * Si la fiche porte une intervention, dans le groupe de son action.
	 */
	protected function isInSheet(array $timeDay, \series\Task $eTask): bool {

		return TimeDayLib::getLine($timeDay, $eTask)->notEmpty();

	}

	/**
	 * La fiche de temps (`page/timeDay.p.php`, L6b), la semaine courante ou celle donnée, avec ses paramètres
	 * d'adresse (`date`, `user`), et les données qu'elle a préparées pour sa vue.
	 */
	protected function renderTimeDay(array $input = [], ?string $week = NULL): array {

		$action = $this->executePage($this->getTimeDayPath($week), $input, 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'la fiche de temps ne se rend pas');

		[$data, , $html] = $this->runView('timeDay', $action, 'timeDay');

		return [
			\Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR),
			$data
		];

	}

	/**
	 * Un geste de la fiche de temps, `doWorkingTime` rendu par sa vue, ou `doTime`, `doDone`, `doTodo`
	 * rendus par `doLine` : ses données et ses instructions, ou l'action qu'il a levée à la place d'une vue.
	 * Comme le client, un geste sur une ligne réémet la variante de la table affichée (`columns`) : celle d'un
	 * rendu de la fiche juste avant lui, sauf quand le cas la donne, celle d'un écran qui n'a pas été rechargé.
	 */
	protected function callTimeDay(string $route, array $input): array {

		// « Quand » s'ouvre sur la semaine de l'écran : sans `when`, l'intervention part pour elle, comme du panneau tel qu'il s'ouvre.
		if($route === 'doCreate') {
			$input += ['when' => $input['week'] ?? \Clock::week()];
		}

		if($route !== 'doWorkingTime' and array_key_exists('columns', $input) === FALSE) {
			[$document] = $this->renderTimeDay(array_intersect_key($input, ['date' => TRUE, 'user' => TRUE]));
			$input['columns'] = $document->getElementById('planning-time-table')?->getAttribute('data-columns');
		}

		$action = $this->executePage('planning/timeDay:'.$route, $input + [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
		], 'POST');

		if(($action instanceof \ViewAction) === FALSE) {
			return [NULL, [], $action];
		}

		[$data, $template] = $this->runView($route === 'doWorkingTime' ? 'doWorkingTime' : 'doLine', $action, 'timeDay');

		return [$data, $template->formatInstructions(), $action];

	}

	/**
	 * La place qu'un écran de la fiche donne à une ligne, que son geste réémet comme le client
	 * (`PlanningTimeDay.send()`, R-Place) ; rien quand la ligne n'est pas à l'écran.
	 */
	protected function getTimePosition(\Dom\HTMLDocument $document, \series\Task $eTask): array {

		$row = $document->getElementById('planning-time-task-'.$eTask['id']);

		if($row === NULL) {
			return [];
		}

		return [
			'dayWeek' => $row->getAttribute('data-day-week'),
		];

	}

	/**
	 * Une route du Jour, un geste (`doDone`, `doTodo`, `doTime`, `doPlanned`, `doCreate`) rendu par la
	 * vue `doTask`, ou un panneau (`create`) : ses données et ses instructions, ou l'action qu'elle a levée
	 * à la place d'une vue.
	 */
	protected function callDay(string $route, array $input, string $method = 'POST'): array {

		// « Quand » s'ouvre sur la semaine de l'écran : sans `when`, l'intervention part pour elle, comme du panneau tel qu'il s'ouvre.
		if($route === 'doCreate') {
			$input += ['when' => $input['week'] ?? \Clock::week()];
		}

		// Chaque geste réémet les zones de « Sans jour » (`PlanningTaskDay.getZones()`) : sans autre précision, celles d'un
		// écran à jour, repliées, comptées avant l'écriture.
		if(str_starts_with($route, 'do')) {
			$input += [
				'zonesOpen' => '',
				'zonesCount' => array_map(fn(array $zone) => (string)$zone['count'], TaskDayLib::getZones($this->eStructure, $input['week'] ?? \Clock::week(), [])),
			];
		}

		$action = $this->executePage('planning/taskDay:'.$route, $input + [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
		], $method);

		if(($action instanceof \ViewAction) === FALSE) {
			return [NULL, [], $action];
		}

		[$data, $template] = $this->runView(str_starts_with($route, 'do') ? 'doTask' : $route, $action, 'taskDay');

		return [$data, $template->formatInstructions(), $action];

	}

	/**
	 * Un geste sur une carte de l'écran des interventions, `doDone`, `doTodo` ou `doTime`, exécuté puis
	 * rendu par la vue commune aux trois, `doTask` : ses données et ses instructions, ou l'action qu'elle
	 * a levée à la place d'une vue.
	 */
	protected function callTask(string $route, \series\Task $eTask, array $input = []): array {

		// La bulle poste le jour qu'elle montre, celui où elle s'ouvre faute d'en avoir choisi un autre. Une semaine à
		// venir n'en a pas : son lundi éprouve le refus d'un jour à venir.
		if($route === 'doTime' and array_key_exists('date', $input) === FALSE) {
			$week = $input['week'] ?? \Clock::week();
			$input['date'] = \planning\TimeTeamLib::getDateForWeek(\series\TaskLib::getById($eTask['id']), $week) ?? week_dates($week)[0];
		}

		$action = $this->executePage('planning/taskWeek:'.$route, $input + [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
			'task' => $eTask['id'],
		], 'POST');

		if(($action instanceof \ViewAction) === FALSE) {
			return [NULL, [], $action];
		}

		[$data, $template] = $this->runView('doTask', $action, 'taskWeek');

		return [$data, $template->formatInstructions(), $action];

	}

	/**
	 * Une route de la page, `open` ou `doHarvest`, exécutée puis rendue par sa vue : ses données et
	 * ses instructions, ou l'action qu'elle a levée à la place d'une vue.
	 */
	protected function call(string $route, array $input, string $method): array {

		$action = $this->executePage('planning/harvestWeek:'.$route, $input + [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
		], $method);

		if(($action instanceof \ViewAction) === FALSE) {
			return [NULL, [], $action];
		}

		// Une route qui choisit une autre vue de son fichier la nomme (`:openerSearch`)
		$path = new \ReflectionProperty(\ViewAction::class, 'path')->getValue($action);

		[$data, $template] = $this->runView(($path !== NULL and str_starts_with($path, ':')) ? substr($path, 1) : $route, $action);

		return [$data, $template->formatInstructions(), $action];

	}

	/** Les refus d'une route et le wrapper sous lequel chacun se lit. */
	protected function getFailWrappers(?\Action $action): array {

		if(($action instanceof \FailAction) === FALSE) {
			return [];
		}

		$wrappers = [];

		foreach(new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action)->get() as [, $name, , $wrapper]) {
			$wrappers[$name] = $wrapper;
		}

		return $wrappers;

	}

	/**
	 * Les codes des refus qu'une route a levés, vides si elle n'a rien refusé.
	 */
	protected function getFails(?\Action $action): array {

		if(($action instanceof \FailAction) === FALSE) {
			return [];
		}

		$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);

		// Une route lève soit le `FailWatch` de son `build()`, soit un refus nommé (`new FailAction('<package>\Module::refus')`).
		if(is_string($fail)) {
			return [$fail];
		}

		return array_map(fn(array $failed) => $failed[1], $fail->get());

	}

	protected function runView(string $name, \ViewAction $action, string $file = 'harvestWeek', string $package = 'planning'): array {

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		// Le registre des vues est global au processus et refuse deux vues du même nom, alors que deux
		// fichiers de vue du package en partagent (`doTask`, `query`) : chaque fichier se charge dans un
		// registre vide, gardé ensuite pour lui. Le chargement est un `require` : un fichier qu'un autre test
		// a déjà inclus ailleurs dans le processus ne remplirait pas le registre vide sous `require_once`,
		// et c'est la garde sur `self::$views` qui le borne à un chargement par fichier.
		$views = new \ReflectionProperty(\View::class, 'views');

		$uri = $package.'/'.$file;

		if(isset(self::$views[$uri]) === FALSE) {
			$views->setValue(NULL, []);
			require \Package::getFileFromUri($uri, 'view');
			self::$views[$uri] = $views->getValue();
		}

		$views->setValue(NULL, self::$views[$uri]);

		$view = \View::get($name, $action);
		$template = new \ReflectionMethod(\View::class, 'getTemplate')->invoke($view);
		$template->setData($data);

		ob_start();
		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template);
		$html = ob_get_clean();

		return [$data, $template, $html];

	}

	/**
	 * La page exécutée par le routeur, avec son constructeur commun, et l'action qu'elle lève.
	 * L'utilisateur en ligne est posé sur `$data` comme `main\PageLib::common()` le pose en HTTP, que le
	 * lanceur de tests court-circuite ; les paramètres de la route viennent du chemin, le reste de
	 * `$input`.
	 */
	protected function executePage(string $path, array $input, string $method): ?\Action {

		$data = new \stdClass();
		$data->eUserOnline = \user\ConnectionLib::getOnline();

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];

		$_REQUEST = $input;

		if($method === 'GET') {
			[$_GET, $_POST] = [$input, []];
		} else {
			[$_GET, $_POST] = [[], $input];
		}

		// Une requête HTTP part d'un processus neuf, sans le matériel qu'un rendu précédent du test a mis en cache :
		// un produit qu'elle crée y manquerait quand elle le relit.
		$this->resetToolCache();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), $data);
			return NULL;
		} catch(\Action $action) {
			return $action;
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

	/**
	 * Le matériel de la structure est gardé en cache pour le processus (`\work\ToolLib::deferred()`), que ni la
	 * transaction annulée d'un test ni une requête simulée ne vident, et que le module ne permet pas de vider :
	 * `ToolCrud::$cache` est privée, d'où la réflexion.
	 */
	protected function resetToolCache(): void {
		new \ReflectionProperty(\work\ToolCrud::class, 'cache')->setValue(NULL, []);
	}

	/**
	 * Joue un script dans `node` : ce qu'il écrit, décodé, puis ses deux sorties brutes pour dire pourquoi
	 * rien ne s'est décodé. Les gestes de l'écran se jouent ainsi, leur classe extraite de `planning.js` et
	 * posée sur un arbre simulé.
	 */
	protected function runNode(string $script): array {

		$process = proc_open(['node', '-'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

		fwrite($pipes[0], $script);
		fclose($pipes[0]);

		$output = stream_get_contents($pipes[1]);
		$errors = stream_get_contents($pipes[2]);

		fclose($pipes[1]);
		fclose($pipes[2]);
		proc_close($process);

		return [json_decode($output, TRUE), $output.$errors];

	}

}
?>
