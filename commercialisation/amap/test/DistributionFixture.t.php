<?php
namespace amap;

/**
 * Le décor des distributions, partagé par `DistributionTest` (le Lib et ses gardes) et par
 * `DistributionPageTest` (l'écran et ses portes) : la boutique de l'AMAP, son point de retrait, un
 * catalogue de producteur, le calendrier réglé, et une saison posée par le chemin du produit.
 *
 * Aucune méthode de test ici : c'est un décor, comme `AmapFixtureTest` dont il hérite.
 */
class DistributionFixtureTest extends AmapFixtureTest {

	const WEEKDAY = 4;

	const NAME_CATALOG = 'zzTest Panier de saison';
	const NAME_POINT = 'zzTest Salle des fêtes';

	public function setUp(): void {

		$this->forgetSeed();

		parent::setUp();

	}

	protected function connect(int $id): void {
		\user\ConnectionLib::setOnline($this->getUser($id));
		$this->forgetSeed();
	}

	/** La boutique de l'AMAP, créée par le chemin du produit si le décor est antérieur au lot. */
	protected function shop(\structure\Structure $eStructure): \shop\Shop {
		return $this->inStructure($eStructure, fn() => $this->openShop($eStructure));
	}

	private function openShop(\structure\Structure $eStructure): \shop\Shop {

		$eShop = \shop\ShopLib::getByAmap($eStructure);

		if($eShop->notEmpty()) {
			return $eShop;
		}

		ConfigurationLib::createShop($eStructure);

		return \shop\ShopLib::getByAmap($eStructure);

	}

	/**
	 * Le point de retrait du décor, qu'il écrit toujours au lieu de reprendre celui que la base
	 * porterait déjà : l'AMAP du semis vit d'un lancement à l'autre, et un lieu qu'une recette, un lot
	 * voisin ou une relecture y pose reste, la transaction de la méthode ne défaisant que ce qu'elle a
	 * écrit. Un décor qui l'adopterait ferait dépendre le nom rendu par le panneau de ce que la base de
	 * dev contient ce jour-là. Elle ne promet pas qu'il soit le seul, ce que `solePoint()` fait.
	 *
	 * L'unique `(structure, name)` de `shopPoint` survit à l'archivage, qui laisse la ligne : le nom du
	 * décor se reprend donc quand il est déjà pris, au lieu d'être réinséré, et ses valeurs sont
	 * réécrites avec, pour que deux lancements partent du même lieu.
	 */
	protected function point(\structure\Structure $eStructure): \shop\Point {
		return $this->inStructure($eStructure, fn() => $this->writePoint($eStructure));
	}

	private function writePoint(\structure\Structure $eStructure): \shop\Point {

		$input = [
			'name' => self::NAME_POINT,
			'address' => "Place de la Mairie",
			'place' => '69670 Vaugneray'
		];

		$ePoint = \shop\Point::model()
			->select(\shop\Point::getSelection())
			->whereStructure($eStructure)
			->whereName(self::NAME_POINT)
			->get();

		$fw = new \FailWatch();

		if($ePoint->notEmpty()) {

			// La structure est posée en entier parce que `acceptSlot()` et `acceptOptions()` lisent
			// `structure['type']`, que la sélection d'un délégué ne charge pas.
			//
			// Le couple type/mode se pose hors de `build()` (`PointLib::acceptTypeAndMode()`) et n'est
			// donc dans aucune liste de propriétés : il s'écrit à la main, sinon l'unique
			// `(structure, name)` rend ici un point d'un autre type, que `getPropertiesUpdate()` ferait
			// lever sur un `match` sans `default`, et qui resterait de son type en base.
			$ePoint['structure'] = $eStructure;
			$ePoint['type'] = \shop\Point::PLACE;
			$ePoint['mode'] = NULL;
			$ePoint['zone'] = NULL;
			$ePoint['slotStart'] = NULL;
			$ePoint['slotEnd'] = NULL;

			$properties = \shop\PointLib::getPropertiesUpdate()($ePoint);

			$ePoint->build($properties, $input);
			$ePoint['status'] = \shop\Point::ACTIVE;

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('point refusé : '.json_encode($fw->get())));

			\shop\PointLib::update($ePoint, [...$properties, 'type', 'mode', 'zone', 'status']);

			return $ePoint;

		}

		$ePoint = new \shop\Point([
			'structure' => $eStructure,
			'type' => \shop\Point::PLACE,
			'mode' => NULL,
			'slotStart' => NULL,
			'slotEnd' => NULL
		]);

		$ePoint->build(\shop\PointLib::getPropertiesCreate()($ePoint), $input);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('point refusé : '.json_encode($fw->get())));

		\shop\PointLib::create($ePoint);

		return $ePoint;

	}

	/**
	 * L'unique lieu de l'AMAP : les autres sont archivés, puis le décor écrit le sien. Ce que le nom
	 * annonce, et que `point()` ne fait pas. Un test qui pose ses propres lieux et demande ensuite une
	 * saison les garde, là où un archivage caché dans `point()` les lui aurait pris sans rien dire.
	 */
	protected function solePoint(\structure\Structure $eStructure): \shop\Point {

		$this->unpoint($eStructure);

		return $this->point($eStructure);

	}

	/**
	 * Plusieurs points sur chaque date, l'état d'une date posée avant le 2026-11-21 : une date neuve ne
	 * reçoit que le point par défaut (`DistributionLib::getCollectionPointsNew()`), et le panneau d'une date
	 * ne lui en écrit qu'un. Sans `build()`, qui accepterait ces points : seule l'écriture du produit ne
	 * sait plus les poser ensemble.
	 */
	protected function carry(\Collection $cDistribution, \shop\Point ...$points): void {

		foreach($cDistribution as $eDistribution) {

			$eDistribution['shopDate']['points'] = array_map(fn(\shop\Point $ePoint) => $ePoint['id'], $points);

			\shop\DateLib::update($eDistribution['shopDate'], ['points']);

		}

	}

	/**
	 * L'AMAP privée de ses points de retrait, par le geste du produit : `PointLib` n'en archive pas
	 * moins que `getByStructure()` n'en rend, qui ne lit que les `ACTIVE` (`shop/lib/Point.l.php:181`).
	 * Précédent : `test/Start.t.php:81`.
	 */
	protected function unpoint(\structure\Structure $eStructure): void {

		$this->inStructure($eStructure, function() use($eStructure) {

			foreach(DistributionLib::getCollectionPoints($eStructure) as $ePoint) {

				$ePoint['status'] = \shop\Point::DELETED;

				\shop\PointLib::update($ePoint, ['status']);

			}

		});

	}

	/**
	 * Un catalogue de producteur ouvert sur toutes les distributions de la boutique de l'AMAP : une
	 * date d'une boutique partagée naît en `date-catalog` et refuse une liste de catalogues vide.
	 * Il est de la structure productrice du décor, ou de celle passée pour une autre AMAP.
	 */
	protected function catalog(\structure\Structure $eStructure, \shop\Shop $eShop, \structure\Structure $eStructureProducer = new \structure\Structure()): \catalog\Catalog {

		// Les rattachements se lisent sur la boutique de l'AMAP, sous l'AMAP comme sa page les lit ; le
		// catalogue et son rattachement s'écrivent sous le producteur, à qui ils appartiennent
		$catalogs = $this->inStructure($eStructure, fn() => DistributionLib::getCollectionCatalogs($eShop));

		if($eStructureProducer->empty()) {
			$eStructureProducer = $this->getStructure($this->structureFirst);
		}

		return $this->inStructure($eStructureProducer, fn() => ($catalogs !== []) ? \catalog\CatalogLib::getById($catalogs[0]) : $this->createCatalog($eStructureProducer, $eShop));

	}

	private function createCatalog(\structure\Structure $eStructureProducer, \shop\Shop $eShop): \catalog\Catalog {

		$fw = new \FailWatch();

		// ⚠️ Le catalogue se retrouve avant de se créer, et pas seulement parce que le décor est
		// rejouable : `name` est unique par structure, et le rattachement qui le porte vit dans la
		// boutique de l'AMAP. Un décor semé sous une AMAP qui a changé de nom depuis en laisse un
		// derrière lui, et la création buterait sur `Catalog::name.duplicate` à chaque lancement.
		$eCatalog = \catalog\Catalog::model()
			->select(\catalog\Catalog::getSelection())
			->whereStructure($eStructureProducer)
			->whereName(self::NAME_CATALOG)
			->get();

		if($eCatalog->empty()) {

			$eCatalog = new \catalog\Catalog(['structure' => $eStructureProducer]);

			$eCatalog->build(\catalog\CatalogLib::getPropertiesCreate(), [
				'name' => self::NAME_CATALOG,
				'type' => $eShop['type'],
				'availability' => \catalog\Catalog::CUSTOM
			]);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('catalogue refusé : '.json_encode($fw->get())));

			\catalog\CatalogLib::create($eCatalog);

		}

		$eRange = new \shop\Range([
			'shop' => $eShop,
			'structure' => $eStructureProducer,
			'department' => NULL,
			'cCatalog' => new \Collection([$eCatalog['id'] => $eCatalog]),
			'cDateAvailable' => new \Collection()
		]);

		$eRange->build(\shop\RangeLib::getPropertiesCreate(), [
			'catalog' => $eCatalog['id'],
			'status' => \shop\Range::AUTO,
			'datesList' => []
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('rattachement refusé : '.json_encode($fw->get())));

		\shop\RangeLib::create($eRange);

		return $eCatalog;

	}

	/** Le calendrier de l'AMAP : jeudi, commandes du lundi 08:00 au mercredi 12:00. */
	protected function configure(\structure\Structure $eStructure): Configuration {
		return $this->inStructure($eStructure, fn() => $this->writeCalendar($eStructure));
	}

	private function writeCalendar(\structure\Structure $eStructure): Configuration {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		$fw = new \FailWatch();

		$properties = [...ConfigurationLib::getPropertiesUpdate(), ...ConfigurationLib::getPropertiesWindow()];

		$eConfiguration->build($properties, [
			'day' => Configuration::THURSDAY,
			'orderStartDays' => 3,
			'orderStartTime' => '08:00',
			'orderEndDays' => 1,
			'orderEndTime' => '12:00'
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('calendrier refusé : '.json_encode($fw->get())));

		ConfigurationLib::update($eConfiguration, $properties);

		return $eConfiguration;

	}

	/**
	 * Une période à venir et les jeudis qu'elle contient, exactement `$weeks`. La période inclut ses deux
	 * bornes comme dans le produit (`getByPeriod()` filtre en BETWEEN) : une fin à `+N weeks` ferait N + 1
	 * jeudis chaque fois que le début tombe un jeudi, soit chaque mardi d'exécution.
	 *
	 * La période part à trente jours, ou une semaine plus tôt quand le premier jeudi serait le dernier de
	 * son mois : le premier mois porte ainsi au moins deux dates, quel que soit le jour du lancement. Une
	 * facture ne réunit que des ventes d'un même mois (`Invoice::sales.month`), et les décors facturent
	 * ensemble les deux premières livraisons ou déplacent la dernière date du premier mois au suivant.
	 * Reculer plutôt qu'avancer ne fait jamais partir la saison plus tard, donc une date fixe qu'un décor
	 * pose après la première livraison ne tombe jamais avant elle ; le prix est un départ possible à
	 * vingt-trois jours, qu'une date placée avant le début doit lire sur ce début plutôt que sur
	 * aujourd'hui.
	 */
	protected function period(int $weeks = 8): array {

		$start = new \DateTimeImmutable(\Clock::date())->modify('+30 days');
		$first = $start->modify('+'.((self::WEEKDAY - (int)$start->format('N') + 7) % 7).' days');

		if($first->modify('+1 week')->format('m') !== $first->format('m')) {
			$start = $first->modify('-1 week');
		}

		$periodStart = $start->format('Y-m-d');
		$periodEnd = new \DateTimeImmutable($periodStart)->modify('+'.$weeks.' weeks -1 day')->format('Y-m-d');

		return [$periodStart, $periodEnd, $this->thursdaysBetween($periodStart, $periodEnd)];

	}

	/** Les jeudis entre deux bornes incluses. */
	protected function thursdaysBetween(string $from, string $to): array {

		$thursdays = [];

		for(
			$day = new \DateTimeImmutable($from);
			$day->format('Y-m-d') <= $to;
			$day = $day->modify('+1 day')
		) {

			if((int)$day->format('N') === self::WEEKDAY) {
				$thursdays[] = $day->format('Y-m-d');
			}

		}

		return $thursdays;

	}

	/**
	 * Si une date de la scène s'écrit avec son année, d'après la règle du produit : celle d'une date qui
	 * ne tombe pas l'année en cours. `period()` part du jour du test, un attendu ne peut donc écrire ni
	 * l'un ni l'autre en dur.
	 */
	protected function isWithYear(string $date): bool {
		return DistributionLib::isOutsideYear($date, \Clock::date());
	}

	protected function prepare(\structure\Structure $eStructure, \shop\Shop $eShop, string $periodStart, string $periodEnd, array $dates): \Collection {

		return $this->inStructure($eStructure, fn() => \shop\DateLib::prepareCollection($eShop, DistributionLib::prepareCollection(
			ConfigurationLib::readByStructure($eStructure),
			$eShop,
			DistributionLib::getCollectionPoints($eStructure),
			['periodStart' => $periodStart, 'periodEnd' => $periodEnd, 'dates' => $dates]
		), 'amap'));

	}

	/**
	 * Le salarié du décor devient vendeur de la première structure du décor : il vend sans la gérer.
	 * L'adhésion s'écrit sans `build()`, qui aurait jugé un formulaire d'invitation : le test veut un
	 * membre déjà entré, avec le rôle qu'il choisit.
	 */
	protected function addSeller(): void {

		$eStructure = $this->getStructure($this->structureFirst);

		$this->inStructure($eStructure, fn() => \structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($this->userEmployee),
			'structure' => $eStructure,
			'role' => \structure\RoleLib::getByStructure($eStructure, withAdmin: FALSE)->find(fn(\structure\Role $eRole) => $eRole['selling'], limit: 1),
			'status' => \structure\Member::IN
		])));

		$this->forgetSeed();

	}

	/**
	 * Une date tenue par le producteur, le premier jeudi après le décalage passé, par défaut trois ans
	 * plus tard, loin de toute période que les tests donnent à leurs contrats et de celles que leur
	 * duplication propose. Un contrat ne s'ouvre que chez qui tient une date à venir
	 * (`Contract::startAt.heldDates`), et un test qui n'éprouve pas les distributions garde ainsi un
	 * contrat qui n'en couvre aucune.
	 */
	protected function holdDate(Producer $eProducer, string $shift = '+3 years'): void {

		// Le jour se pose par le bureau, comme la saison, et le compte connecté se rend à la sortie : le
		// test qui appelle n'a pas forcément quelqu'un de connecté, et poursuit avec qui il avait.
		$eUserInitial = \user\ConnectionLib::getOnline();
		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($eProducer['amap']['id']);

		$this->configure($eStructureAmap);

		$eShop = $this->shop($eStructureAmap);
		$this->point($eStructureAmap);
		$this->catalog($eStructureAmap, $eShop);

		$from = new \DateTimeImmutable(\Clock::date())->modify($shift);
		$day = $this->thursdaysBetween($from->format('Y-m-d'), $from->modify('+6 days')->format('Y-m-d'))[0];

		// Un autre rattachement de la même AMAP a pu poser ce jour : il ne naît alors aucune distribution,
		// et le producteur tient celle qui existe.
		$this->inStructure($eStructureAmap, function() use($eStructureAmap, $eShop, $eProducer, $day) {

			if(DistributionLib::getByAmap($eStructureAmap)->find(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate'] === $day)->empty()) {

				$fw = new \FailWatch();

				$cDate = $this->prepare($eStructureAmap, $eShop, $day, $day, [$day]);

				$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('date lointaine refusée : '.json_encode($fw->get())));

				DistributionLib::createCollection($eStructureAmap, $cDate);

			}

			$cDistribution = DistributionLib::getByAmap($eStructureAmap)->find(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate'] === $day);

			DistributionHolderLib::synchronizeByProducer($eProducer, $cDistribution, $cDistribution);

		});

		\user\ConnectionLib::setOnline($eUserInitial);
		$this->forgetSeed();

	}

	/** Une saison posée, rendue relue depuis la base. */
	protected function season(\structure\Structure $eStructure, int $weeks = 8): \Collection {

		$eShop = $this->shop($eStructure);
		$this->point($eStructure);
		$this->catalog($eStructure, $eShop);

		[$periodStart, $periodEnd, $thursdays] = $this->period($weeks);

		$fw = new \FailWatch();

		$cDate = $this->prepare($eStructure, $eShop, $periodStart, $periodEnd, $thursdays);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('saison refusée : '.json_encode($fw->get())));

		return $this->inStructure($eStructure, function() use($eStructure, $cDate) {

			DistributionLib::createCollection($eStructure, $cDate);

			return DistributionLib::getByAmap($eStructure);

		});

	}

	/**
	 * L'AMAP sans jour de distribution réglé : l'état de dix configurations sur douze en dev, et celui
	 * d'où part le refus `Distribution::seasonDay`.
	 */
	protected function unconfigure(\structure\Structure $eStructure): void {

		$this->inStructure($eStructure, function() use($eStructure) {

			$eConfiguration = ConfigurationLib::readByStructure($eStructure);
			$eConfiguration['day'] = NULL;

			ConfigurationLib::update($eConfiguration, ['day']);

		});

	}

	/**
	 * Toutes les distributions de l'AMAP annulées : la collection n'est pas vide, et pourtant la saison
	 * n'en retient plus aucune. Le geste est celui du produit, l'action groupée de l'écran.
	 */
	protected function cancelAll(\Collection $cDistribution): void {

		DistributionLib::updateStatusCollection($cDistribution, Distribution::CANCELED);

	}

	/**
	 * La boutique de l'AMAP sans aucun contrat ouvert : l'état d'une AMAP qui vient de naître, que le
	 * décor ne rend plus une fois `catalog()` passé. Le retrait emprunte le geste du produit.
	 */
	protected function uncatalog(\shop\Shop $eShop): void {

		foreach(\shop\RangeLib::getByShop($eShop) as $ccRange) {

			foreach($ccRange as $eRange) {
				\shop\RangeLib::dissociate($eRange, TRUE);
			}

		}

	}

	/** La borne de fenêtre attendue, calculée à part de `DateLib::getWindowAt()` qu'elle contrôle. */
	protected function window(string $date, int $days, string $hour): string {

		return new \DateTimeImmutable($date)->modify('-'.$days.' days')->format('Y-m-d').' '.$hour.':00';

	}

	/**
	 * L'écran des distributions, rendu sur ce que sa page prépare.
	 *
	 * Le fichier de vue n'est pas chargé : `View::__construct()` enregistre les vues par **nom** dans une
	 * table globale au processus, et `update` y est déjà pris par le premier fichier de vue du package
	 * qu'un lancement complet a chargé. Passer par la page couvre la chaîne qui compte (la porte, le Lib,
	 * ce que `$data` porte) ; la vue, elle, ne fait que déléguer à l'UI appelée ici.
	 *
	 * Le titre est rendu avec le corps : la vue le pose en `mainTitle` et il porte la roue, donc un
	 * contrôle sur l'écran qui ne le verrait pas croirait la roue disparue.
	 */
	protected function screen(\structure\Structure $eStructure, bool $select = FALSE, bool $past = FALSE): string {

		// La sélection et les mois passés se demandent à la page et non à l'UI : c'est elle qui, en
		// sélection, ne déplie plus aucune distribution, et qui choisit les dates montrées. Un drapeau passé
		// au seul rendu rendrait un écran que la route ne sert pas.
		$get = array_filter(['select' => $select ? 1 : NULL, 'past' => $past ? 1 : NULL], fn($value) => $value !== NULL);

		$action = $this->executePageAction('ferme/'.$eStructure['id'].'/distributions', $get, 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$uiDistribution = new DistributionUi();

		return $uiDistribution->getTitle($data->eStructure, $data->summary, $data->seasonMissing, $data->hasDistribution, $data->hasUpcoming, $data->seasonCreate, $data->select, $data->months)
			.$uiDistribution->getScreen($data->eStructure, $data->cDistributionShown, $data->cDistributionFollowing, $data->cDistributionComing, $data->calendar, $data->pointLegend, $data->cDistributionCanceled, $data->upcoming, $data->eDistributionUnfolded, $data->duties, $data->summary, $data->seasonMissing, $data->hasDistribution, $data->seasonCreate, $data->select, $data->past, $data->hasPast);

	}

	/**
	 * Le panneau « Poser les dates », rendu sur ce que sa page prépare : le point de retrait, le jour, la
	 * fermeture des commandes, la période et les dates dont la saison sera faite.
	 *
	 * ⚠️ Il ne s'appelle que sur une AMAP qui a son lieu, son jour et sa fenêtre de commande : sinon la
	 * route renvoie à l'écran des distributions au lieu de rendre le panneau, et la lecture de
	 * `ViewAction::data` lèverait. C'est la garde, pas une limite du décor, et
	 * `testSeasonPanelRouteLeadsBackToWhatIsMissing()` l'éprouve.
	 */
	protected function seasonPanel(\structure\Structure $eStructure): string {

		$action = $this->executePageAction('amap/distribution:createCollection', ['amap' => $eStructure['id']], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$panel = new DistributionUi()->createCollection($data->eStructure, $data->calendar, $data->weekday, $data->ePointDefault, $data->eConfiguration, $data->producers);

		// Le bouton est au pied : le formulaire entier se lit de l'ouverture à la fermeture.
		return $panel->dialogOpen.$panel->body.$panel->footer.$panel->dialogClose;

	}

	/**
	 * Un renvoi lu en entier : sa classe, son adresse et son statut HTTP. `executePage()` ne rend que la
	 * classe, et le statut compte autant qu'elle, un 301 restant dans le navigateur quand l'état qui l'a
	 * motivé a changé.
	 *
	 * Sur une action qui n'en est pas un, les deux dernières valeurs sont nulles plutôt que lues : la
	 * comparaison échoue alors en nommant la classe reçue, au lieu de lever sur la lecture.
	 */
	protected function redirect(?\Action $action): array {

		if($action instanceof \RedirectAction === FALSE) {
			return [($action === NULL) ? 'aucune action' : get_class($action), NULL, NULL];
		}

		return [
			\RedirectAction::class,
			new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action),
			new \ReflectionProperty(\RedirectAction::class, 'httpStatus')->getValue($action)
		];

	}

	/** Une distribution reculée dans le passé, comptée en jours depuis aujourd'hui. */
	protected function backdate(Distribution $eDistribution, int $days): void {

		$this->redate($eDistribution, new \DateTimeImmutable(\Clock::date())->modify('-'.$days.' days')->format('Y-m-d'));

	}

	/**
	 * Une distribution portée à une date donnée, sa fenêtre de commandes suivant.
	 *
	 * Le produit refuse de dater une livraison dans le passé (`shop\Date::deliveryDate.expired`), ce qui
	 * est le bon refus pour un utilisateur et le mauvais pour un décor : la valeur se pose donc ici sur
	 * l'élément, et `update()` l'écrit sans repasser par `build()`.
	 *
	 * `period()` ouvre la saison à vingt-trois jours au plus tôt, ce qu'aucune fenêtre d'envoi ni aucun
	 * délai d'inscription réaliste n'atteint : un décor qui éprouve ces délais rapproche donc une date, au
	 * lieu de régler des délais de plus de trois semaines qui passeraient les contrôles sans rien dire du
	 * produit.
	 */
	protected function redate(Distribution $eDistribution, string $date): void {

		$eDate = $eDistribution['shopDate'];

		$eDate['deliveryDate'] = $date;
		$eDate['orderStartAt'] = \shop\DateLib::getWindowAt($date, 3, '08:00');
		$eDate['orderEndAt'] = \shop\DateLib::getWindowAt($date, 1, '12:00');

		\shop\DateLib::update($eDate, ['deliveryDate', 'orderStartAt', 'orderEndAt']);

	}

	/** La classe de ce qu'un geste lève, ou NULL s'il passe. */
	protected function throws(\Closure $callback): ?string {

		try {
			$callback();
		} catch(\Throwable $t) {
			return $t::class;
		}

		return NULL;

	}

	/** La donnée d'un bloc chargé par le socle, comme le redessine un geste, ou `NULL` quand il n'a rien à dire. */
	protected function loadBlock(\structure\Structure $eStructure, string $block): ?array {

		$entry = \dashboard\DashboardLib::loadBlock($eStructure, $block);

		return ($entry === NULL) ? NULL : $entry['data'];

	}

}
?>
