<?php
namespace amap;

/**
 * Les postes de permanence d'une AMAP : ce qu'il y a à tenir sur une distribution, et pour combien de
 * personnes.
 *
 * Un poste appartient à **une** distribution, jamais à la saison : R-52 veut qu'on le corrige date par
 * date. Le modèle de la saison, lui, est explicite depuis le 2026-09-21 : la liste que le bureau
 * déclare vit sur `Configuration.duties`, et ce Lib ne fait que la poser sur les dates — sur toutes
 * celles à venir quand le bureau le demande (`synchronizeUpcoming()`), sur chaque date neuve quand la
 * saison se pose (`copyFromTemplate()`).
 */
class DutyLib extends DutyCrud {

	/** Le nombre de prochaines dates que le bloc des permanences de l'accueil regarde (`getToStaff()`), un mois de distributions hebdomadaires. */
	const TO_STAFF_DATES = 4;

	/** Le nombre de prochaines dates que porte le planning envoyé aux adhérents (`getToSend()`), deux mois de distributions hebdomadaires. */
	const PLANNING_SENT_DATES = 8;

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['name', 'places', 'point'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['name', 'places'];
	}

	public static function getNew(Distribution $eDistribution): Duty {

		return new Duty([
			'distribution' => $eDistribution
		]);

	}

	/**
	 * Pose sur un poste à ajouter à une date les points où il peut se tenir (`cPoint`), ceux que
	 * `Duty::properties()` accepte du POST : les points actifs de la date.
	 */
	public static function preparePoints(Duty $e): void {

		$e->expects(['distribution']);

		DistributionLib::fillPoints(new \Collection([$e['distribution']]));

		$e['cPoint'] = $e['distribution']['cPoint'];

	}

	/**
	 * Les dates à venir telles que l'écran des permanences les lit, annulées comprises, chacune portant
	 * sa pile sous `cDuty` et ce que `applyStaffing()` pose à côté. Une date annulée garde ses postes
	 * (`fillWithdrawn()`) et ses deux droits à faux (`Duty::acceptWrite()`) : l'écran la montre sans
	 * geste, et ce qui ne veut que les dates à tenir la retire par `getStaffable()`.
	 *
	 * Reçoit les dates de l'AMAP lues par `DistributionLib::getByAmap()`. Une date qui ne tombe pas
	 * l'année en cours porte son année (`DistributionLib::fillWithYear()`), l'écran n'ayant
	 * aucun titre de période.
	 *
	 * Point d'entrée **unique** : l'affichage, les gestes et l'accueil partent d'ici, donc la réponse
	 * ciblée d'un geste ne peut pas diverger du rendu complet. Quatre recopies de ces appels se
	 * périmeraient une par une, et rien ne le signalerait — c'est la forme de
	 * `quotation\SuggestionLib::getRefreshed()`, appelée par chacune des actions qui remplacent une ligne.
	 */
	public static function getPlanning(\Collection $cDistributionAmap): \Collection {

		$today = \Clock::date();

		$cDistribution = self::getUpcoming($cDistributionAmap, $today);

		DistributionLib::fillWithYear($cDistribution);

		self::fillStaffing($cDistribution);
		self::applyAssertions($cDistribution);

		DistributionLib::fillPoints($cDistribution);
		self::applyPoints($cDistribution);
		self::applyColumns($cDistribution, self::getColumns($cDistribution));

		return $cDistribution;

	}

	/** Les postes d'une distribution, dans l'ordre où ils ont été déclarés. */
	public static function getByDistribution(Distribution $eDistribution): \Collection {

		return Duty::model()
			->select(['id', 'distribution', 'point', 'name', 'places'])
			->whereDistribution($eDistribution)
			->sort(['id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Les postes de plusieurs distributions, un groupe par distribution, toutes servies : l'écran
	 * parcourt les distributions et lit le groupe de chacune, y compris de celles qui n'en portent
	 * aucun. Une distribution absente du résultat obligerait chaque lecteur à s'en garder.
	 */
	public static function getByDistributions(\Collection $cDistribution): \Collection {

		$ccDuty = new \Collection();

		foreach($cDistribution as $eDistribution) {
			$ccDuty[$eDistribution['id']] = new \Collection();
		}

		if($cDistribution->empty()) {
			return $ccDuty;
		}

		$cDuty = Duty::model()
			->select(['id', 'distribution', 'point', 'name', 'places'])
			->whereDistribution('IN', $cDistribution)
			->sort(['id' => SORT_ASC])
			->getCollection();

		foreach($cDuty as $eDuty) {
			$ccDuty[$eDuty['distribution']['id']][$eDuty['id']] = $eDuty;
		}

		return $ccDuty;

	}

	/**
	 * Les distributions qui peuvent porter des permanences : celles qui restent à tenir. La borne est la même que celle de `Duty::acceptWrite()`, qui refuse les autres.
	 */
	public static function getStaffable(\Collection $cDistribution, string $today): \Collection {

		return $cDistribution->find(fn(Distribution $eDistribution) => (
			$eDistribution['status'] === Distribution::ACTIVE and
			$eDistribution['shopDate']['deliveryDate'] >= $today
		), clone: FALSE);

	}

	/** Les distributions à venir, annulées comprises : celles que l'écran des permanences liste. */
	public static function getUpcoming(\Collection $cDistribution, string $today): \Collection {

		return $cDistribution->find(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate'] >= $today, clone: FALSE);

	}

	/**
	 * Ce qui reste à pourvoir sur les `TO_STAFF_DATES` prochaines dates, que le bloc des permanences de
	 * l'accueil compte (`DashboardLib::getDuties()`).
	 *
	 * Une date annulée n'y entre pas, et ne compte pas non plus dans la borne : elle n'a rien à pourvoir,
	 * et la compter ferait disparaître du bloc une date qui en a. Sur chaque date retenue, `cDutyToStaff`
	 * porte ses postes qui manquent de monde (`free > 0`, la règle de `applyStaffing()`), chacun avec le
	 * point à nommer (`ePoint`, règle de `fillPoint()`) ; une date dont rien ne manque n'y est pas.
	 *
	 * `places` compte les places à pourvoir, ce que le compteur du bloc annonce, et `eDistributionLast`
	 * est la dernière des dates regardées, celle qui borne le bloc, qu'elle ait un manque ou non.
	 *
	 * Les dates retenues sont des copies, qui portent `cDutyToStaff` sans toucher aux distributions que
	 * l'appelant lit à côté ; leur année est celle que `getPlanning()` a posée.
	 *
	 * @return array{cDistribution: \Collection, places: int, eDistributionLast: Distribution}
	 */
	public static function getToStaff(\Collection $cDistribution): array {

		$cDistributionNext = new \Collection();

		foreach($cDistribution as $eDistribution) {

			if($eDistribution['status'] !== Distribution::ACTIVE) {
				continue;
			}

			$cDistributionNext[$eDistribution['id']] = clone $eDistribution;

			if($cDistributionNext->count() === self::TO_STAFF_DATES) {
				break;
			}

		}

		$cDistributionToStaff = new \Collection();
		$places = 0;

		foreach($cDistributionNext as $eDistribution) {

			$severalPoints = ($eDistribution['cPoint']->count() > 1);

			$cDutyToStaff = new \Collection();

			foreach($eDistribution['cDuty'] as $eDuty) {

				if($eDuty['free'] <= 0) {
					continue;
				}

				$eDuty['ePoint'] = $severalPoints ? $eDuty->getPointAmong($eDistribution['cPoint']) : new \shop\Point();

				$cDutyToStaff[$eDuty['id']] = $eDuty;
				$places += $eDuty['free'];

			}

			if($cDutyToStaff->notEmpty()) {
				$eDistribution['cDutyToStaff'] = $cDutyToStaff;
				$cDistributionToStaff[$eDistribution['id']] = $eDistribution;
			}

		}

		return [
			'cDistribution' => $cDistributionToStaff,
			'places' => $places,
			'eDistributionLast' => $cDistributionNext->empty() ? new Distribution() : $cDistributionNext->last()
		];

	}

	/**
	 * Les dates du planning que le bureau envoie aux adhérents : les `PLANNING_SENT_DATES` prochaines
	 * dates qui se tiennent (`getStaffable()`) et portent au moins un poste, dans l'ordre des jours.
	 *
	 * Une date annulée n'y est pas, son annulation ayant déjà prévenu ses inscrits (`notifyCanceled()`),
	 * et une date sans poste n'y est pas non plus : aucune ne compte dans la borne, qui ne regarde que
	 * les dates qu'on peut écrire.
	 *
	 * Reçoit la sortie de `getPlanning()` et ne relit rien : chaque date garde ce que le planning y a
	 * posé, ses postes rangés par point (`cPointDuty`), son année (`withYear`), et sur chaque poste ses
	 * inscrits (`cVolunteer`), leur nombre (`filled`) et les places qui lui restent (`free`, négatif sur
	 * un poste trop rempli). Le texte de l'envoi peut ainsi nommer les inscrits ou ne compter que les
	 * places, sans autre lecture.
	 */
	public static function getToSend(\Collection $cDistributionPlanning): \Collection {

		return self::getStaffable($cDistributionPlanning, \Clock::date())->find(
			fn(Distribution $eDistribution) => $eDistribution['cDuty']->notEmpty(),
			limit: self::PLANNING_SENT_DATES,
			clone: FALSE
		);

	}

	/**
	 * Les postes de ces distributions et leurs inscrits, lus puis comptés (`applyStaffing()`), pour le
	 * planning des permanences et la feuille d'une distribution.
	 */
	public static function fillStaffing(\Collection $cDistribution): void {

		$ccDuty = self::getByDistributions($cDistribution);

		self::applyStaffing($cDistribution, $ccDuty, VolunteerLib::getByDuties(self::flatten($ccDuty)));

	}

	/**
	 * Pose ce que l'écran lit et qui n'est aucune colonne : sur chaque distribution, sa pile de postes,
	 * le nombre de personnes attendues, le nombre de ses postes qui manquent de monde et si ses postes
	 * s'écrivent encore, et le nombre de ses inscrits ; sur chaque poste, le nombre d'inscrits et les
	 * places qui lui restent (`free`).
	 *
	 * La pile posée, ce qui se compte se dérive d'elle et ne se maintient plus à côté : un nombre de
	 * postes gardé en propriété serait un second exemplaire de la même donnée, que le prochain geste
	 * pourrait désynchroniser sans qu'aucun contrôle ne le voie.
	 *
	 * `unstaffed` compte des **postes** et non des places : l'accueil l'étiquette « postes non pourvus »
	 * (`DashboardUi`). Sommer `places - filled` donnait le nombre de personnes qui manquent, soit 39 là
	 * où treize piles montraient 26 postes (recette `ui`, 2026-09-21).
	 *
	 * `free` n'est jamais ramené à zéro : un poste dont on a baissé les places sous ses inscrits
	 * (`synchronize()`) en a moins que zéro, et il est tenu comme tout poste à `free <= 0`, le miroir
	 * exact de `unstaffed`. Ses inscrits comptent tous dans `filled`, aucun n'ayant été désinscrit.
	 *
	 * `staffing` dit où en est la date, par la règle de sa pastille (`DutyUi::getFilledBadge()`) :
	 * complète quand aucun poste ne manque de monde, sans inscrit quand personne ne s'est inscrit, en
	 * partie pourvue sinon. Une date sans poste n'a pas d'état, comme elle n'a pas de pastille.
	 *
	 * Les deux droits de la ligne ne se posent pas ici mais dans `applyAssertions()` : une lecture qui
	 * ne les rend pas n'a pas à les payer, et une passe sans membre connecté n'a pas de droit à peser.
	 */
	public static function applyStaffing(\Collection $cDistribution, \Collection $ccDuty, \Collection $ccVolunteer): void {

		foreach($cDistribution as $eDistribution) {

			$places = 0;
			$filled = 0;
			$unstaffed = 0;

			foreach($ccDuty[$eDistribution['id']] as $eDuty) {

				$eDuty['cVolunteer'] = $ccVolunteer[$eDuty['id']];
				$eDuty['filled'] = $eDuty['cVolunteer']->count();
				$eDuty['free'] = $eDuty['places'] - $eDuty['filled'];

				$places += $eDuty['places'];
				$filled += $eDuty['filled'];

				if($eDuty['free'] > 0) {
					$unstaffed++;
				}

			}

			$eDistribution['cDuty'] = $ccDuty[$eDistribution['id']];
			$eDistribution['places'] = $places;
			$eDistribution['filled'] = $filled;
			$eDistribution['unstaffed'] = $unstaffed;

			if($eDistribution['cDuty']->empty()) {
				$eDistribution['staffing'] = NULL;
			} else if($unstaffed === 0) {
				$eDistribution['staffing'] = Duty::STAFFING_COMPLETE;
			} else if($filled === 0) {
				$eDistribution['staffing'] = Duty::STAFFING_NONE;
			} else {
				$eDistribution['staffing'] = Duty::STAFFING_PARTIAL;
			}

		}

	}

	/**
	 * Les deux droits que la pile de postes rend, posés sur la date.
	 *
	 * Ils ne relèvent pas du même geste : ouvrir le panneau écrit un **poste**, « Inscrire quelqu'un »
	 * écrit une **inscription**, et les deux cesseront de coïncider quand le planning s'ouvrira au
	 * collectif. D'où deux questions, et non une.
	 *
	 * Chacune se pose **sur la date et non sur chaque poste** : `Duty::canWrite()` comme `acceptWrite()`
	 * ne lisent que la distribution, et `Volunteer::canSignup()` comme `acceptWrite()` la lisent à
	 * travers le poste, donc la réponse est la même pour tous les postes d'une date et pour celui qu'on
	 * y ajoute. Les poser ici évite de charger la distribution entière sous chaque poste pour reposer N
	 * fois les mêmes questions.
	 *
	 * ⚠️ Séparée de `applyStaffing()`, qui compte, parce qu'un droit se pèse contre un membre connecté :
	 * une passe `->cron()` n'en a aucun, et une lecture qui ne rend pas ces deux gestes les payait pour
	 * rien. Seul `getPlanning()` appelle cette passe, et ses lecteurs sont les gestes qu'elle ouvre : la
	 * roue et les liens « Inscrire quelqu'un » de la page Permanences (`DutyUi::getDate()`), et les
	 * lignes du bloc des permanences de l'accueil (`DashboardLib::getDuties()`).
	 */
	public static function applyAssertions(\Collection $cDistribution): void {

		foreach($cDistribution as $eDistribution) {

			$eDistribution['assertDuty'] = self::getNew($eDistribution)->assertCreate();
			$eDistribution['assertVolunteer'] = VolunteerLib::getNew(self::getNew($eDistribution))->assertCreate();

		}

	}

	/**
	 * Les postes de chaque date rangés par point de retrait (G11-11) : `cPointDuty` porte un point par
	 * point de la date, dans l'ordre de la date, chacun avec ses postes sous `cDuty`, y compris aucun.
	 * Un poste se range au point que `Duty::getPointAmong()` lui donne.
	 *
	 * Les points sont des copies et non ceux de `cPoint` : une même ligne de point sert toutes les dates
	 * qui le portent, et chaque date y poserait ses postes par-dessus ceux de la précédente.
	 *
	 * Une date qui ne sert aucun point garde un groupe, sans point, où tombent tous ses postes : aucun
	 * poste ne doit disparaître de l'écran parce que sa date n'a plus de lieu.
	 *
	 * Lit `cDuty` (`applyStaffing()`) et `cPoint` (`DistributionLib::fillPoints()`).
	 */
	public static function applyPoints(\Collection $cDistribution): void {

		foreach($cDistribution as $eDistribution) {

			$eDistribution->expects(['cDuty', 'cPoint']);

			$cPointDuty = new \Collection();

			foreach($eDistribution['cPoint'] as $pointId => $ePoint) {
				$cPointDuty[$pointId] = clone $ePoint;
				$cPointDuty[$pointId]['cDuty'] = new \Collection();
			}

			if($cPointDuty->empty()) {
				$cPointDuty[] = new \shop\Point([
					'cDuty' => new \Collection()
				]);
			}

			foreach($eDistribution['cDuty'] as $eDuty) {

				$ePoint = $eDuty->getPointAmong($eDistribution['cPoint']);
				$ePointDuty = $ePoint->empty() ? $cPointDuty->first() : $cPointDuty[$ePoint['id']];

				$ePointDuty['cDuty'][$eDuty['id']] = $eDuty;

			}

			$eDistribution['cPointDuty'] = $cPointDuty;

		}

	}

	/**
	 * Une date que la grille de la page Permanences range par colonnes : une date tenue d'un seul point.
	 * Une date annulée tient sur une case, et une date de plusieurs points range ses postes sous chacun
	 * de ses points (`cPointDuty`), un même nom pouvant se tenir à deux points ce jour-là.
	 *
	 * Lit `cPointDuty` (`applyPoints()`).
	 */
	public static function isGrid(Distribution $eDistribution): bool {

		return (
			$eDistribution['status'] === Distribution::ACTIVE and
			$eDistribution['cPointDuty']->count() <= 1
		);

	}

	/**
	 * Les colonnes de la grille, une par nom de poste, dans l'ordre où chaque nom paraît la première fois
	 * en suivant les dates puis les postes de chaque date : le nom, tel qu'il est écrit la première fois,
	 * sous une clé qui l'identifie (`getColumnsOfDate()`). Seules les dates de la grille en ouvrent
	 * (`isGrid()`). Les colonnes d'un même nom se suivent, rangées à la place de la première, et en
	 * portent le libellé : une date qui double un poste l'écrirait sinon en bout de grille, loin de son
	 * homonyme, et sous une autre casse que le téléphone afficherait telle quelle (`[data-label]::before`,
	 * `main/main/static/css/component.css`).
	 *
	 * @return array<string, string>
	 */
	public static function getColumns(\Collection $cDistribution): array {

		$columnsByName = [];
		$labels = [];

		foreach($cDistribution as $eDistribution) {

			if(self::isGrid($eDistribution) === FALSE) {
				continue;
			}

			foreach(self::getColumnsOfDate($eDistribution) as $column => $eDuty) {

				$name = mb_strtolower($eDuty['name']);
				$labels[$name] ??= $eDuty['name'];

				$columnsByName[$name][$column] = $labels[$name];

			}

		}

		return array_merge(...array_values($columnsByName));

	}

	/**
	 * Les postes d'une date sous la clé de leur colonne. Deux postes du même nom sur une date sont
	 * possibles, aucun index ne les refusant (`amap.yml`) : la clé porte donc le rang du nom dans la
	 * date, et le second prend la seconde colonne de ce nom au lieu d'effacer le premier. Le nom se
	 * compare sans la casse, comme la base le compare (`@collate(general)`).
	 *
	 * @return array<string, Duty>
	 */
	protected static function getColumnsOfDate(Distribution $eDistribution): array {

		$columns = [];
		$ranks = [];

		foreach($eDistribution['cDuty'] as $eDuty) {

			$name = mb_strtolower($eDuty['name']);
			$ranks[$name] = ($ranks[$name] ?? 0) + 1;

			$columns[$name.'#'.$ranks[$name]] = $eDuty;

		}

		return $columns;

	}

	/**
	 * Pose sur chaque date de la grille ses postes rangés par colonne (`dutyColumns`), une entrée par
	 * colonne de l'écran : un poste vide là où la date n'a pas ce poste, la case restant vide au bureau
	 * et disparaissant au téléphone. Les autres dates n'en portent aucune.
	 *
	 * @param array<string, string> $columns rendu par `getColumns()`
	 */
	public static function applyColumns(\Collection $cDistribution, array $columns): void {

		foreach($cDistribution as $eDistribution) {

			if(self::isGrid($eDistribution) === FALSE) {
				$eDistribution['dutyColumns'] = [];
				continue;
			}

			$columnsOfDate = self::getColumnsOfDate($eDistribution);
			$dutyColumns = [];

			foreach(array_keys($columns) as $column) {
				$dutyColumns[$column] = array_key_exists($column, $columnsOfDate) ? $columnsOfDate[$column] : new Duty();
			}

			$eDistribution['dutyColumns'] = $dutyColumns;

		}

	}

	/**
	 * Pose sur chaque poste le point à nommer (`ePoint`) : celui où il se tient quand sa date sert
	 * plusieurs points, aucun sinon, une date d'un seul point n'ayant rien à distinguer. C'est ce qui
	 * garde « Mes permanences », l'accueil et les courriels d'une AMAP d'un seul point tels qu'avant.
	 *
	 * Lit `cPoint` sur la distribution de chaque poste (`DistributionLib::fillPoints()`).
	 */
	public static function fillPoint(\Collection $cDuty): void {

		foreach($cDuty as $eDuty) {

			$cPoint = $eDuty['distribution']['cPoint'];

			$eDuty['ePoint'] = ($cPoint->count() > 1) ? $eDuty->getPointAmong($cPoint) : new \shop\Point();

		}

	}

	/** Les postes de toutes les distributions en une seule collection, pour les lectures qui les prennent en bloc. */
	public static function flatten(\Collection $ccDuty): \Collection {

		$cDuty = new \Collection();

		foreach($ccDuty as $cDutyDistribution) {

			foreach($cDutyDistribution as $eDuty) {
				$cDuty[$eDuty['id']] = $eDuty;
			}

		}

		return $cDuty;

	}

	/**
	 * Ce que l'écran compte des dates à tenir, une fois ici : les deux membres des gardes d'écran vide,
	 * et sous `staffing` le nombre de dates par état (`applyStaffing()`), que la ligne de chiffres
	 * affiche. Une date annulée n'en fait pas partie, elle ne se tient plus, ni une date sans poste, qui
	 * n'a pas d'état.
	 *
	 * `upcomingDuties` est le second membre de la garde « aucun poste », l'autre étant la liste déclarée.
	 * Il compte des **postes** et non des inscriptions : une saison entièrement pourvue en porte autant
	 * qu'une saison où personne ne s'est inscrit, donc la garde ne se rend pas vide le jour où le
	 * collectif se remplit.
	 */
	public static function getSummary(\Collection $cDistribution): array {

		$upcoming = 0;
		$upcomingDuties = 0;
		$staffing = [
			Duty::STAFFING_NONE => 0,
			Duty::STAFFING_PARTIAL => 0,
			Duty::STAFFING_COMPLETE => 0
		];

		foreach($cDistribution as $eDistribution) {

			if($eDistribution['status'] !== Distribution::ACTIVE) {
				continue;
			}

			$upcoming++;
			$upcomingDuties += $eDistribution['cDuty']->count();

			if($eDistribution['staffing'] !== NULL) {
				$staffing[$eDistribution['staffing']]++;
			}

		}

		return [
			'upcoming' => $upcoming,
			'upcomingDuties' => $upcomingDuties,
			'staffing' => $staffing
		];

	}

	/**
	 * Le filtre que l'écran applique : un état de `Duty::STAFFINGS` que la ligne de chiffres compte. Il
	 * vient de l'adresse ou d'un geste, donc de n'importe qui : toute autre valeur rend la grille
	 * entière. Un état que plus aucune date ne porte, parce qu'un geste a vidé son chiffre, la rend
	 * aussi, plutôt que de cacher toutes les dates derrière un chiffre qui n'est plus écrit.
	 */
	public static function getFilter(?string $filter, array $summary): ?string {

		if(in_array($filter, Duty::STAFFINGS, TRUE) and $summary['staffing'][$filter] > 0) {
			return $filter;
		}

		return NULL;

	}

	/**
	 * Combien de postes portent ces distributions, sans en charger aucun : la page des réglages n'en
	 * rend pas la liste, elle n'en lit que le nombre, pour savoir si sa case « Remplacer » remplacerait
	 * quelque chose.
	 *
	 * `EXPLAIN` sur le décor de recette : `type: index`, `key: amapDuty_index_0`, `rows: 26`,
	 * `Extra: Using where; Using index` — l'index `["distribution"]` couvre la requête.
	 *
	 * Un `IN` vide rend `(0)` et donc zéro ligne (`framework/core/Module.php`, `whereBuild()`) : la
	 * garde n'est là que pour ne pas payer la requête quand la saison n'a plus de date.
	 */
	public static function countByDistributions(\Collection $cDistribution): int {

		if($cDistribution->empty()) {
			return 0;
		}

		return Duty::model()
			->whereDistribution('IN', $cDistribution)
			->count();

	}

	/**
	 * Ce que l'annulation d'une distribution retire de ses permanences, pour la ligne « Permanences
	 * retirées » de son panneau (G9-19 T4) : les postes, leurs places, celles qui sont prises et les
	 * inscrits que l'annulation prévient, comptés par la règle de l'envoi (`selectNotified()`). Les
	 * postes restent attachés à la distribution, et la rétablir les rend tels quels.
	 */
	public static function fillWithdrawn(Distribution $e): void {

		$cDuty = self::getByDistribution($e);

		self::applyWithdrawn($e, $cDuty, VolunteerLib::getByDuties($cDuty));

	}

	/**
	 * Les dates à venir de l'écran des distributions : ce que l'annulation de chacune retire
	 * (`fillWithdrawn()`) et, quand l'AMAP tient des permanences, où en est sa permanence
	 * (`fillStaffing()`). Les deux comptent les mêmes postes et les mêmes inscrits, lus une seule fois
	 * pour toutes les dates. Le panneau qui annule une sélection les lit de même, sans la permanence.
	 */
	public static function fillWithdrawnByDistributions(\Collection $cDistribution, bool $staffing): void {

		$ccDuty = self::getByDistributions($cDistribution);
		$ccVolunteer = VolunteerLib::getByDuties(self::flatten($ccDuty));

		foreach($cDistribution as $eDistribution) {
			self::applyWithdrawn($eDistribution, $ccDuty[$eDistribution['id']], $ccVolunteer);
		}

		if($staffing) {
			self::applyStaffing($cDistribution, $ccDuty, $ccVolunteer);
		}

	}

	private static function applyWithdrawn(Distribution $e, \Collection $cDuty, \Collection $ccVolunteer): void {

		// `$ccVolunteer` peut porter les inscrits d'autres dates (`fillWithdrawnByDistributions()`) :
		// seuls comptent ceux des postes de celle-ci.
		$taken = 0;

		foreach($cDuty as $eDuty) {
			$taken += $ccVolunteer[$eDuty['id']]->count();
		}

		$e['dutiesWithdrawn'] = [
			'duties' => $cDuty->count(),
			'places' => (int)$cDuty->sum('places'),
			'taken' => $taken,
			'notified' => self::selectNotified($e, $cDuty, $ccVolunteer)->count()
		];

	}

	/**
	 * Les e-mails de l'annulation d'une distribution aux inscrits de ses permanences
	 * (`selectNotified()`), au nom du collectif, une fois la transaction validée. Rend le nombre
	 * d'e-mails remis à `SendLib`, seule mesure qu'un test peut lire.
	 */
	public static function notifyCanceled(Distribution $e): int {

		$e->expects(['amap', 'shopDate']);

		$cDuty = self::getByDistribution($e);
		$cVolunteerNotified = self::selectNotified($e, $cDuty, VolunteerLib::getByDuties($cDuty));

		if($cVolunteerNotified->empty()) {
			return 0;
		}

		$eStructureAmap = \structure\StructureLib::getById($e['amap']);

		// Le créneau des faits vit sur les points de retrait, que `MailUi` ne va pas chercher.
		DistributionLib::fillPoints(new \Collection([$e]));
		DistributionLib::fillWithYear(new \Collection([$e]));

		foreach($cVolunteerNotified as $eVolunteer) {

			$eDuty = $eVolunteer['duty'];
			$eDuty['distribution'] = $e;

			self::fillPoint(new \Collection([$eDuty]));

			new \mail\SendLib()
				->setStructure($eStructureAmap)
				->setCustomer($eVolunteer['customer'])
				->setFromName($eStructureAmap['name'])
				->setTo($eVolunteer['customer']['email'])
				->setReplyTo($eStructureAmap['legalEmail'])
				->setContent(...MailUi::getDutyCanceledMail($eStructureAmap, $eDuty, $eVolunteer['customer']))
				->send();

		}

		return $cVolunteerNotified->count();

	}

	/**
	 * Parmi les inscrits des postes, ceux qu'une annulation prévient, chacun avec son poste : ceux qui
	 * ont une adresse et font encore partie de l'AMAP, comme le rappel les choisit (`remindByAmap()`).
	 * Personne pour une distribution passée, que plus aucune permanence n'attend.
	 */
	private static function selectNotified(Distribution $e, \Collection $cDuty, \Collection $ccVolunteer): \Collection {

		$e->expects(['shopDate' => ['deliveryDate']]);

		$cVolunteerNotified = new \Collection();

		if($e['shopDate']['deliveryDate'] < \Clock::date()) {
			return $cVolunteerNotified;
		}

		foreach($cDuty as $eDuty) {

			foreach($ccVolunteer[$eDuty['id']] as $eVolunteer) {

				if(
					$eVolunteer['customer']['email'] === NULL or
					$eVolunteer['customer']['status'] !== \selling\Customer::ACTIVE
				) {
					continue;
				}

				$eVolunteer['duty'] = $eDuty;
				$cVolunteerNotified[$eVolunteer['id']] = $eVolunteer;

			}

		}

		return $cVolunteerNotified;

	}

	/**
	 * La passe de nuit du rappel : un courriel à chaque personne inscrite sur un poste dont la
	 * distribution entre dans la fenêtre de `dutyRemindDays`.
	 *
	 * Forme de `MembershipLib::remind()`, y compris le nombre d'envois rendu et le `find()` sur les
	 * configurations, `Collection::filter()` mutant la collection qu'il filtre.
	 *
	 * La marque ne se pose que lorsqu'un courriel est **réellement** parti : un poste que personne ne
	 * tient, ou dont les inscrits n'ont pas d'adresse, reste à `remindedAt IS NULL` et la nuit suivante
	 * le reprend. En revanche, quelqu'un qui s'inscrit sur un poste déjà rappelé ne l'est pas, et c'est
	 * voulu : il vient de faire le geste qu'on lui rappellerait.
	 *
	 * `$mentioned` porte, par poste, les clients que l'e-mail de ce qui reste à régler vient de
	 * prévenir de leur permanence dans le même passage (`RemindLib::remindPayment()`) : ils ne
	 * reçoivent pas un second rappel, et le poste compte comme rappelé pour eux.
	 *
	 * @param array<int, list<int>> $mentioned par identifiant de poste, les identifiants de client
	 */
	public static function remind(array $mentioned = []): int {

		$cConfiguration = Configuration::model()
			->select(['amap' => \structure\StructureElement::getSelection(), 'features', 'dutyRemindDays'])
			->whereDutyRemindDays('!=', NULL)
			->getCollection()
			->find(fn(Configuration $eConfiguration) => $eConfiguration->hasFeature('duties'));

		$sent = 0;

		foreach($cConfiguration as $eConfiguration) {
			$sent += self::remindByAmap($eConfiguration, $mentioned);
		}

		return $sent;

	}

	/**
	 * Le rappel pour une AMAP, dont `remind()` additionne les envois.
	 *
	 * @param array<int, list<int>> $mentioned comme pour `remind()`
	 */
	public static function remindByAmap(Configuration $eConfiguration, array $mentioned = []): int {

		$sent = 0;

		$eCustomize = \mail\CustomizeLib::getByType($eConfiguration['amap'], Configuration::CUSTOMIZE_REMIND_DUTY);

		foreach(self::getRemindable($eConfiguration) as $eDuty) {

			$customersMentioned = $mentioned[$eDuty['id']] ?? [];

			$mails = self::getRemindMails($eConfiguration, $eDuty, $eCustomize, $customersMentioned);

			foreach($mails as [$to, $eCustomer, $content]) {

				new \mail\SendLib()
					->setStructure($eConfiguration['amap'])
					->setCustomer($eCustomer)
					->setFromName($eConfiguration['amap']['name'])
					->setTo($to)
					->setReplyTo($eConfiguration['amap']['legalEmail'])
					->setContent(...$content)
					->send();

			}

			// Un inscrit que l'e-mail des règlements a déjà prévenu compte comme rappelé (`remind()`).
			if(
				$mails === [] and
				array_intersect($eDuty['cVolunteer']->getColumnCollection('customer')->getIds(), $customersMentioned) === []
			) {
				continue;
			}

			$eDuty['remindedAt'] = \Clock::datetime();

			Duty::model()
				->select(['remindedAt'])
				->update($eDuty);

			$sent += count($mails);

		}

		return $sent;

	}

	/**
	 * Ce que `remindByAmap()` remet à `SendLib` pour un poste : par inscrit joignable, son adresse,
	 * l'adhérent et le contenu de son rappel. À part de l'envoi, que `SendLib::send()` ne laisse pas
	 * lire en dev : c'est ici que se prouve que chaque e-mail salue son destinataire.
	 *
	 * Les inscrits que l'e-mail de ce qui reste à régler a déjà prévenus (`$customersMentioned`) et
	 * ceux qu'on ne peut pas joindre n'en reçoivent pas.
	 *
	 * @param list<int> $customersMentioned les identifiants de client déjà prévenus pour ce poste
	 * @return array<int, array{string, \selling\Customer, array}>
	 */
	public static function getRemindMails(Configuration $eConfiguration, Duty $eDuty, \mail\Customize $eCustomize, array $customersMentioned): array {

		$mails = [];

		foreach($eDuty['cVolunteer'] as $eVolunteer) {

			$eCustomer = $eVolunteer['customer'];

			if(
				in_array($eCustomer['id'], $customersMentioned, TRUE) or
				$eCustomer['email'] === NULL or
				$eCustomer['status'] !== \selling\Customer::ACTIVE
			) {
				continue;
			}

			// Une copie par inscrit : construire les rappels ne pose rien sur le poste reçu.
			$eDutyMail = clone $eDuty;
			$eDutyMail['eConfiguration'] = $eConfiguration;
			$eDutyMail['eCustomer'] = $eCustomer;

			$mails[] = [$eCustomer['email'], $eCustomer, MailUi::getDutyRemindMail($eDutyMail, $eCustomize)];

		}

		return $mails;

	}

	/**
	 * Les postes à rappeler pour une AMAP : ceux des distributions de la fenêtre que personne n'a
	 * encore rappelés, chacun portant ses inscrits et sa distribution.
	 *
	 * La distribution est **repointée** sur l'élément de la collection lue, et non laissée au délégué
	 * que la sous-sélection hydrate : c'est lui qui porte la date de boutique et le point de retrait,
	 * que le courriel rend.
	 *
	 * `cPoint` se pose sur les seules distributions qui portent un poste à rappeler, comme
	 * `getAlertable()` le fait après son filtre : posé sur toute la fenêtre, il lirait les points de
	 * distributions déjà rappelées.
	 */
	public static function getRemindable(Configuration $eConfiguration): \Collection {

		$cDistribution = DistributionLib::getByAmapUntil(
			$eConfiguration['amap'],
			self::getWindowEnd($eConfiguration['dutyRemindDays'])
		);

		if($cDistribution->empty()) {
			return new \Collection();
		}

		$cDuty = Duty::model()
			->select(['id', 'distribution', 'point', 'name', 'places'])
			->whereDistribution('IN', $cDistribution)
			->whereRemindedAt(NULL)
			->sort(['id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		$ccVolunteer = VolunteerLib::getByDuties($cDuty);

		$cDistributionRemindable = new \Collection();

		foreach($cDuty as $eDuty) {

			$eDistribution = $cDistribution[$eDuty['distribution']['id']];

			$eDuty['distribution'] = $eDistribution;
			$eDuty['cVolunteer'] = $ccVolunteer[$eDuty['id']];

			$cDistributionRemindable[$eDistribution['id']] = $eDistribution;

		}

		DistributionLib::fillPoints($cDistributionRemindable);
		DistributionLib::fillWithYear($cDistributionRemindable);

		self::fillPoint($cDuty);

		return $cDuty;

	}

	/**
	 * La passe de nuit de l'alerte : un courriel, et un seul, à l'adresse légale du collectif par
	 * distribution de la fenêtre de `dutyAlertDays` qui garde un poste vide.
	 *
	 * Pas de `setCustomer()` ni de `setReplyTo()` : ce corps-ci ne demande aucune réponse, il mène au
	 * planning par son bouton. La copie au bureau de l'annonce de désistement pose bien un `setReplyTo`
	 * sur cette même adresse (`VolunteerLib::notifyWithdrawal()`), parce que son corps à elle dit
	 * « répondez à cet e-mail ». Pas de `setFromName()` non plus : c'est le logiciel qui alerte son
	 * utilisateur, et le courriel porte son gabarit.
	 */
	public static function alert(): int {

		$cConfiguration = Configuration::model()
			->select(['amap' => \structure\StructureElement::getSelection(), 'features', 'dutyAlertDays'])
			->whereDutyAlertDays('!=', NULL)
			->getCollection()
			->find(fn(Configuration $eConfiguration) => $eConfiguration->hasFeature('duties'));

		$sent = 0;

		foreach($cConfiguration as $eConfiguration) {

			foreach(self::getAlertable($eConfiguration) as $eDistribution) {

				new \mail\SendLib()
					->setStructure($eConfiguration['amap'])
					->setTo($eConfiguration['amap']['legalEmail'])
					->setContent(...MailUi::getDutyAlertMail($eConfiguration, $eDistribution))
					->send();

				DistributionLib::markDutyAlerted($eDistribution);

				$sent++;

			}

		}

		return $sent;

	}

	/**
	 * Les distributions à alerter pour une AMAP : celles de la fenêtre, jamais alertées, qui portent au
	 * moins un poste non pourvu.
	 *
	 * Elle rend des distributions et vit pourtant dans `DutyLib` : `unstaffed` n'a qu'un lieu de
	 * calcul, `applyStaffing()`, et le recompter chez `DistributionLib` en ferait un second exemplaire
	 * de la même règle.
	 *
	 * La pile de postes reste posée sur chaque date rendue : le corps du courriel liste les postes à
	 * pourvoir, et les relire coûterait une requête par envoi.
	 */
	public static function getAlertable(Configuration $eConfiguration): \Collection {

		$cDistribution = DistributionLib::getByAmapUntil(
			$eConfiguration['amap'],
			self::getWindowEnd($eConfiguration['dutyAlertDays'])
		)->find(fn(Distribution $eDistribution) => $eDistribution['dutyAlertEmailedAt'] === NULL, clone: FALSE);

		if($cDistribution->empty()) {
			return $cDistribution;
		}

		$ccDuty = self::getByDistributions($cDistribution);

		self::applyStaffing($cDistribution, $ccDuty, VolunteerLib::getByDuties(self::flatten($ccDuty)));

		$cDistributionAlertable = $cDistribution->find(fn(Distribution $eDistribution) => $eDistribution['unstaffed'] > 0, clone: FALSE);

		DistributionLib::fillPoints($cDistributionAlertable);
		DistributionLib::fillWithYear($cDistributionAlertable);

		return $cDistributionAlertable;

	}

	/**
	 * Le dernier jour de la fenêtre d'une passe, à partir du délai réglé.
	 *
	 * Les deux passes retiennent un intervalle et non le seul jour du délai : une nuit de cron sautée
	 * décale l'envoi au lieu de le supprimer, et c'est la marque posée après l'envoi qui l'empêche de
	 * repartir.
	 */
	public static function getWindowEnd(int $days): string {

		return new \DateTimeImmutable(\Clock::date())->modify('+'.$days.' days')->format('Y-m-d');

	}

	/**
	 * Un poste retiré emporte ses inscriptions : rien en base ne les y attacherait, l'ORM ne posant
	 * aucune contrainte étrangère, et une ligne orpheline ne se retrouve plus par aucune lecture.
	 *
	 * ⚠️ D'où les deux régimes. Le geste date par date refuse un poste que quelqu'un tient, parce que
	 * le retirer désinscrirait des gens sans le leur dire. Le **report**, lui, emporte : `synchronize()`
	 * appelle `self::delete($eDuty, refuseIfTaken: FALSE)` sur les postes que la liste du collectif ne
	 * porte plus, sans rien demander à personne. Le drapeau ne commande que le refus : les inscriptions
	 * partent avec le poste dans les deux cas, puisqu'il n'en reste aucune quand le refus ne se lève pas. C'est l'arbitrage du 2026-09-21, verbatim « Oui, et le
	 * bouton le dit » : le report écrase une correction faite date par date, et c'est le libellé du
	 * bouton qui l'annonce. La divergence entre les deux chemins est voulue.
	 */
	public static function delete(Duty $e, bool $refuseIfTaken = TRUE): void {

		Duty::model()->beginTransaction();

			// ⚠️ Le même verrou de tête que `VolunteerLib::create()`, et pris d'abord comme lui : une
			// suppression doit vider la table fille en premier, donc sans lui les deux transactions
			// prendraient les mêmes lignes dans l'ordre inverse et InnoDB en tuerait une avec
			// `Deadlock found`. La fenêtre est celle d'un report qui retire un poste pendant qu'on s'y
			// inscrit.
			//
			// ⚠️ Il n'ouvre la transaction que sur le geste date par date, et c'est `refuseIfTaken` qui
			// les sépare : le report appelle depuis une transaction déjà ouverte et déjà lue, donc
			// depuis un instantané de REPEATABLE READ antérieur à l'attente du verrou. Le compte
			// ci-dessous n'est donc juste que là où il se demande.
			Duty::model()->whereId($e)->getForUpdate();

			// Pas de `return` avant le `commit()` : il laisserait le compteur de transactions à 1 et le
			// COMMIT ne partirait jamais.
			if($refuseIfTaken and VolunteerLib::countByDuty($e) > 0) {

				// `Duty::acceptDelete()` a déjà posé la question, mais hors transaction et avant le verrou :
				// une inscription validée entre les deux serait emportée sans un mot.
				Duty::fail('taken');

			} else {

				VolunteerLib::deleteByDuty($e);

				parent::delete($e);

			}

		Duty::model()->commit();

	}

	/**
	 * Le modèle que le bureau déclare — la liste des postes du collectif —, jugé **une fois** : le report
	 * l'écrit sur N dates et `copyFromTemplate()` sur chaque date neuve, or N appels à `build()`
	 * lèveraient N fois le même refus, `Fail::log()` ne dédoublonnant pas.
	 *
	 * Rend un tableau de lignes `name`/`places`/`point`/`previous` dans l'ordre posté, `point` étant
	 * l'identifiant du point de retrait de la ligne, nul quand le formulaire n'en pose pas (une AMAP d'un
	 * seul point), et `previous` le nom que la ligne portait à l'ouverture du formulaire, nul pour une
	 * ligne ajoutée (`getRenames()`). La liste enregistrée ne garde pas `previous`
	 * (`ConfigurationLib::updateDuties()`). Un refus laisse la liste incomplète, et c'est le `FailWatch`
	 * de l'appelant qui arrête avant toute écriture.
	 *
	 * `$input` porte `name`, `places` et `point`, toujours des tableaux : l'appelant les prend par
	 * `POST(…, 'array')`. `previous` peut manquer, une ligne sans ancien nom se lisant comme une ligne ajoutée.
	 * `$cPoint` est la liste des points de l'AMAP, les seuls qu'une ligne peut porter.
	 */
	public static function prepareTemplate(array $input, \Collection $cPoint): array {

		$indexes = array_keys($input['name']);

		if(count($indexes) > Duty::LIMIT) {
			Duty::fail('tooMany');
			return [];
		}

		$lines = [];
		$names = [];
		$refused = FALSE;

		foreach($indexes as $index) {

			// Un POST forgé peut imbriquer un cran de plus (`name[0][0]`), et `(array)` du cadriciel ne
			// déplie pas : `settype()` rendrait alors la chaîne « Array », après un `Warning` qui se
			// glisse dans le corps de la réponse et casse le `JSON.parse` du client. Le refus est
			// explicite plutôt qu'un saut silencieux, un saut sur toutes les lignes valant liste vide,
			// donc report qui efface.
			if(is_scalar($input['name'][$index]) === FALSE) {
				Duty::fail('name.check', wrapper: 'name['.$index.']');
				$refused = TRUE;
				continue;
			}

			// Même raison côté `places`, où le cast entier rend 1 sans rien dire : une ligne forgée
			// écrirait un poste que personne n'a demandé. Et côté `point`, pour la même ligne forgée.
			if(is_scalar($input['places'][$index] ?? '') === FALSE) {
				Duty::fail('places.check', wrapper: 'places['.$index.']');
				$refused = TRUE;
				continue;
			}

			if(is_scalar($input['point'][$index] ?? '') === FALSE) {
				Duty::fail('point.check', wrapper: 'point['.$index.']');
				$refused = TRUE;
				continue;
			}

			// Une ligne vide des deux côtés est un emplacement que le formulaire propose et que le bureau
			// n'a pas rempli : `build()` la refuserait sur `name`, alors qu'elle ne demande rien.
			//
			// Les deux champs sont postés en tableaux séparés : rien n'oblige `places` à porter les mêmes
			// index que `name`, et une valeur absente se lit comme une valeur vide.
			if(
				$input['name'][$index] === '' and
				($input['places'][$index] ?? '') === ''
			) {
				continue;
			}

			$l = new \PropertyList('create');

			$eDuty = new Duty([
				'cPoint' => $cPoint
			]);

			$eDuty->buildIndex(self::getPropertiesCreate(), $input, $index, $l);

			if($l->getInvalid() !== []) {
				$refused = TRUE;
				continue;
			}

			$point = $eDuty['point']->empty() ? NULL : $eDuty['point']['id'];

			// Le report aligne les postes d'une date sur cette liste **par leur point et leur nom**, faute
			// de rien qui relie un poste du 10 septembre à son jumeau du 17 ; une ligne renommée retrouve
			// les siens par l'ancien nom qu'elle poste (`getRenames()`). Deux lignes du même nom au même
			// point ne disent donc pas quoi aligner sur quoi. Le même nom à deux points reste possible,
			// c'est l'accueil de chacun. Deux postes du même nom sur une seule date restent possibles
			// aussi, le panneau d'une date ne posant aucun alignement.
			$key = $point.'|'.$eDuty['name'];

			if(in_array($key, $names, TRUE)) {
				Duty::fail('name.duplicate', wrapper: 'name['.$index.']');
				$refused = TRUE;
				continue;
			}

			$names[] = $key;

			// L'ancien nom voyage caché (`ConfigurationUi::getDutyLine()`), ce n'est pas une saisie : une
			// valeur que seul un POST forgé imbrique se lit comme une ligne ajoutée, le sens qu'avait toute
			// ligne avant ce champ, et non comme un refus.
			$previous = $input['previous'][$index] ?? '';

			$lines[] = [
				'name' => $eDuty['name'],
				'places' => $eDuty['places'],
				'point' => $point,
				'previous' => (is_string($previous) and $previous !== '') ? $previous : NULL
			];

		}

		// Arbitré le 2026-09-21, verbatim « Refuser la liste vide » : le report exige au moins
		// un poste. Vider les permanences d'une saison reste possible date par date, par le geste qui
		// demande confirmation ; ce bouton-ci annonce un report, pas un effacement.
		//
		// Le refus ne double pas celui d'une ligne déjà rejetée : elle dit déjà pourquoi il ne reste rien,
		// et « déclarez au moins un poste » par-dessus enverrait le bureau ajouter une ligne alors qu'il
		// a une ligne à corriger.
		if($lines === [] and $refused === FALSE) {
			Duty::fail('empty');
		}

		return $lines;

	}

	/**
	 * Les lignes renommées depuis l'ouverture du formulaire : l'ancien nom de chacune, indexé par la clé
	 * `point|nom` de la ligne posée, que `prepareTemplate()` garde unique.
	 *
	 * Seul compte un ancien nom que la liste d'avant portait au même point, les deux points ramenés à
	 * ceux de l'AMAP comme partout ailleurs (`Duty::getPointAmongById()`). Un formulaire ouvert sur une
	 * autre liste est déjà refusé (`getFingerprint()`), mais un POST forgé peut poster l'empreinte juste
	 * et un ancien nom quelconque, qui renommerait sinon un poste posé date par date, que la liste du
	 * collectif n'a jamais porté.
	 *
	 * @param array $lines la liste posée, par `prepareTemplate()`
	 * @param array $linesBefore la liste enregistrée jusque-là, par `getTemplate()`
	 * @return array<string, string>
	 */
	public static function getRenames(array $lines, array $linesBefore, \Collection $cPoint): array {

		$keysBefore = array_map(fn(array $line) => self::getKey(Duty::getPointAmongById($line['point'], $cPoint), $line['name']), $linesBefore);

		$renames = [];

		foreach($lines as $line) {

			if(
				$line['previous'] === NULL or
				$line['previous'] === $line['name'] or
				in_array(self::getKey(Duty::getPointAmongById($line['point'], $cPoint), $line['previous']), $keysBefore, TRUE) === FALSE
			) {
				continue;
			}

			$renames[self::getLineKey($line)] = $line['previous'];

		}

		return $renames;

	}

	/**
	 * L'empreinte de la liste du collectif telle que le formulaire des réglages la montre : chaque ligne
	 * avec son point, son nom et son effectif, dans l'ordre où elle s'affiche, donc cadre par cadre dans
	 * une AMAP de plusieurs points (`groupTemplate()`). Le formulaire la poste, et l'enregistrement la
	 * recalcule sur la liste relue sous verrou (`ConfigurationLib::updateDuties()`) : un formulaire
	 * ouvert avant qu'un autre membre du bureau n'ajoute, ne retire, ne renomme une ligne ou n'en change
	 * l'effectif est refusé. Enregistré tel quel, il effacerait ce que l'autre a posé, et son report
	 * retirerait les postes de la ligne ajoutée avec leurs inscrits.
	 *
	 * Le point est celui du cadre et non celui que la ligne enregistre : une ligne dont le point n'est
	 * plus à l'AMAP s'affiche au premier, et c'est ce que le bureau a sous les yeux qui compte.
	 *
	 * L'empreinte ne protège que d'un formulaire périmé : un POST forgé la recalcule sans peine, et
	 * n'obtient rien qu'il n'obtiendrait en rechargeant la page.
	 */
	public static function getFingerprint(Configuration $eConfiguration, \Collection $cPoint): string {

		$lines = self::getTemplate($eConfiguration, $cPoint);

		$shown = [];

		if($cPoint->count() > 1) {

			foreach(self::groupTemplate($lines, $cPoint) as $ePointDuty) {

				foreach($ePointDuty['duties'] as $line) {
					$shown[] = [$ePointDuty['id'], $line['name'], $line['places']];
				}

			}

		} else {

			foreach($lines as $line) {
				$shown[] = [NULL, $line['name'], $line['places']];
			}

		}

		return hash('sha256', json_encode($shown));

	}

	/**
	 * Renomme sur les distributions à venir les postes des lignes renommées, et rien d'autre : c'est ce
	 * que fait l'enregistrement de la liste sans le report.
	 *
	 * Le nom suit toujours, case cochée ou non : l'adhérent lit le nom du poste de sa date, et une liste
	 * renommée qui lui laisserait l'ancien ne dirait plus la même chose que les réglages. Le poste reste
	 * le même, ses inscriptions et son rappel déjà envoyé avec.
	 *
	 * Chaque poste se renomme d'après le nom qu'il portait en entrant ici : deux noms échangés suivent
	 * ainsi chacun leur poste, au lieu de se confondre au second.
	 *
	 * Tous les postes d'une date qui portent l'ancien nom au point de la ligne prennent le nouveau, un
	 * double ajouté à la main compris : sans le report, rien n'aligne une date sur la liste, donc rien ne
	 * dit lequel des deux est celui de la liste. Le report, lui, n'en garde qu'un (`synchronize()`).
	 *
	 * Un poste à la fois par `update()` et non une écriture de masse : la clé d'un poste se lit après
	 * le repli de son point sur ceux de la date (`Duty::getPointAmong()`), que SQL ne sait pas faire.
	 *
	 * @param array<string, string> $renames par `getRenames()`
	 */
	public static function renameUpcoming(\Collection $cDistribution, array $lines, array $renames): void {

		DistributionLib::fillPoints($cDistribution);

		Duty::model()->beginTransaction();

			$ccDuty = self::getByDistributions($cDistribution);

			foreach($cDistribution as $eDistribution) {

				$names = self::getRenamesOfDate($eDistribution, $lines, $renames);

				foreach($ccDuty[$eDistribution['id']] as $eDuty) {

					$key = self::getKey($eDuty->getPointAmong($eDistribution['cPoint']), $eDuty['name']);

					if(array_key_exists($key, $names)) {
						$eDuty['name'] = $names[$key];
						self::update($eDuty, ['name']);
					}

				}

			}

		Duty::model()->commit();

	}

	/**
	 * Les renommages d'une date, de la clé `point|ancien nom` d'un poste au nouveau nom, pour les seules
	 * lignes que la date reçoit (`selectLines()`), à leur point de cette date.
	 */
	private static function getRenamesOfDate(Distribution $eDistribution, array $lines, array $renames): array {

		$names = [];

		foreach(self::selectLines($lines, $eDistribution['cPoint']) as $line) {

			$lineKey = self::getLineKey($line);

			if(array_key_exists($lineKey, $renames)) {
				$names[self::getKey(self::getLinePoint($line, $eDistribution['cPoint']), $renames[$lineKey])] = $line['name'];
			}

		}

		return $names;

	}

	/** La clé d'une ligne de la liste, à son point posé et non à celui d'une date : celle que `prepareTemplate()` garde unique. */
	private static function getLineKey(array $line): string {
		return $line['point'].'|'.$line['name'];
	}

	/**
	 * Aligne les postes de **toutes** les distributions à venir sur la liste posée : ajout, `places`,
	 * nom d'une ligne renommée et retrait compris.
	 *
	 * Arbitré le 2026-09-21, verbatim « Oui, et le bouton le dit » : le report écrase une
	 * correction faite date par date, sans annulation, et c'est le libellé du bouton qui l'annonce.
	 *
	 * Une ligne renommée retrouve d'abord le poste de son ancien nom (`$renames`, par `getRenames()`) :
	 * sans lui, le poste se lirait retiré, et partirait avec ses inscrits sans que personne ne soit
	 * prévenu.
	 *
	 * ⚠️ La lecture des postes précède ici les verrous que `delete()` prendra, ce que le point d'entrée
	 * `ModuleModel::getForUpdate()` interdit : l'instantané de REPEATABLE READ s'ouvre à cette lecture,
	 * et rien de ce qui se relirait derrière les verrous ne verrait une écriture validée pendant
	 * l'attente. Admis sur ce seul chemin parce que rien ne s'y relit : `delete()` y reçoit
	 * `refuseIfTaken: FALSE` et ne compte donc pas les inscrits, et `VolunteerLib::deleteByDuty()`
	 * supprime par condition. Les verrous n'y servent qu'à sérialiser les retraits.
	 */
	public static function synchronizeUpcoming(\Collection $cDistribution, array $lines, array $renames = []): void {

		DistributionLib::fillPoints($cDistribution);

		Duty::model()->beginTransaction();

			$ccDuty = self::getByDistributions($cDistribution);

			foreach($cDistribution as $eDistribution) {
				self::synchronize($eDistribution, $ccDuty[$eDistribution['id']], $lines, $renames);
			}

		Duty::model()->commit();

	}

	/**
	 * Une date alignée sur la liste. Les postes existants sont indexés par point et par nom, et consommés
	 * au fur et à mesure ; ce qui reste à la fin n'est plus dans la liste, et part.
	 *
	 * L'index porte une **file** par clé et non un poste : deux postes du même nom sur une date sont
	 * possibles, et un index à un seul niveau en perdrait un sans rien dire.
	 *
	 * Un poste s'indexe au point où il se tient (`Duty::getPointAmong()`) et une ligne au sien : un
	 * poste posé sans point retrouve donc la ligne du même nom au premier point de la date, et prend ce
	 * point plutôt que de partir avec ses inscrits. La date ne reçoit que les lignes des points qu'elle
	 * sert (`selectLines()`), et le poste d'un point qu'elle ne sert plus n'est plus dans la liste.
	 *
	 * Les lignes renommées prennent leur poste avant les autres : une ligne neuve qui reprend l'ancien
	 * nom d'une ligne renommée prendrait sinon le poste de celle-ci, et ses inscrits avec.
	 */
	private static function synchronize(Distribution $eDistribution, \Collection $cDuty, array $lines, array $renames): void {

		$dutiesByKey = [];

		foreach($cDuty as $eDuty) {
			$dutiesByKey[self::getKey($eDuty->getPointAmong($eDistribution['cPoint']), $eDuty['name'])][] = $eDuty;
		}

		$linesSelected = self::selectLines($lines, $eDistribution['cPoint']);
		$dutiesTaken = [];

		foreach($linesSelected as $position => $line) {

			$lineKey = self::getLineKey($line);

			$dutiesTaken[$position] = array_key_exists($lineKey, $renames) ?
				self::takeByKey($dutiesByKey, self::getKey(self::getLinePoint($line, $eDistribution['cPoint']), $renames[$lineKey])) :
				new Duty();

		}

		foreach($linesSelected as $position => $line) {

			$ePoint = self::getLinePoint($line, $eDistribution['cPoint']);
			$eDuty = $dutiesTaken[$position]->notEmpty() ? $dutiesTaken[$position] : self::takeByKey($dutiesByKey, self::getKey($ePoint, $line['name']));

			if($eDuty->empty()) {

				self::create(new Duty([
					'distribution' => $eDistribution,
					'point' => self::getLinePointPosed($line, $ePoint),
					'name' => $line['name'],
					'places' => $line['places']
				]));

				continue;

			}

			$properties = [];

			if($eDuty['name'] !== $line['name']) {
				$eDuty['name'] = $line['name'];
				$properties[] = 'name';
			}

			if($eDuty['places'] !== $line['places']) {
				$eDuty['places'] = $line['places'];
				$properties[] = 'places';
			}

			$ePointPosed = self::getLinePointPosed($line, $ePoint);

			if($eDuty['point']->is($ePointPosed) === FALSE) {
				$eDuty['point'] = $ePointPosed;
				$properties[] = 'point';
			}

			if($properties !== []) {
				self::update($eDuty, $properties);
			}

		}

		foreach($dutiesByKey as $dutiesLeft) {

			foreach($dutiesLeft as $eDuty) {
				self::delete($eDuty, refuseIfTaken: FALSE);
			}

		}

	}

	/** Retire de l'index le premier poste de cette clé, et rend un poste vide quand il n'y en a plus. */
	private static function takeByKey(array &$dutiesByKey, string $key): Duty {

		if(($dutiesByKey[$key] ?? []) === []) {
			return new Duty();
		}

		return array_shift($dutiesByKey[$key]);

	}

	private static function getKey(\shop\Point $ePoint, string $name): string {
		return ($ePoint->empty() ? '' : $ePoint['id']).'|'.$name;
	}

	/**
	 * Les lignes qu'une date reçoit : celles des points qu'elle sert, et celles qui n'en portent aucun,
	 * qui se tiennent au premier point de chaque date. Une ligne du Préau ne pose rien sur une date où
	 * l'AMAP ne distribue pas au Préau.
	 */
	public static function selectLines(array $lines, \Collection $cPoint): array {

		return array_values(array_filter($lines, fn(array $line) => (
			$line['point'] === NULL or
			$cPoint->offsetExists($line['point'])
		)));

	}

	/** Le point où se tient la ligne à cette date, par la même règle qu'un poste (`Duty::getPointAmong()`). */
	private static function getLinePoint(array $line, \Collection $cPoint): \shop\Point {
		return Duty::getPointAmongById($line['point'], $cPoint);
	}

	/**
	 * Le point que le poste porte en base : celui où la ligne se tient à cette date, et aucun quand la
	 * ligne n'en porte pas, c'est-à-dire dans une AMAP d'un seul point (`getTemplate()`). Une telle AMAP
	 * garde ainsi des postes sans point, comme avant le lot.
	 */
	private static function getLinePointPosed(array $line, \shop\Point $ePoint): \shop\Point {
		return ($line['point'] === NULL) ? new \shop\Point() : $ePoint;
	}

	/**
	 * Les points de retrait de l'AMAP où un poste de la liste du collectif peut se tenir, indexés par
	 * leur id, dans l'ordre de la saison : le premier est celui où se range une ligne sans point.
	 */
	public static function getPoints(\structure\Structure $eStructure): \Collection {

		// Indexée ici et non par `reindex()`, qui groupe en sous-collections.
		$cPoint = new \Collection();

		foreach(DistributionLib::getCollectionPoints($eStructure) as $ePoint) {
			$cPoint[$ePoint['id']] = $ePoint;
		}

		return $cPoint;

	}

	/**
	 * La liste du collectif telle que les écrans et les écritures la lisent, chaque ligne avec sa clé
	 * `point`, ramenée aux points de l'AMAP (`getPoints()`) : l'écran qui la montre et le report qui la
	 * pose lisent ainsi la même liste.
	 *
	 * Une ligne se lit sans point, donc au premier point de chaque date, quand son point n'est plus
	 * l'un de ceux de l'AMAP, et dans une AMAP d'un seul point, qui n'a rien à distinguer : sans quoi
	 * une ligne d'un point retiré ne se poserait plus sur aucune date, alors que les réglages la
	 * montrent au premier point.
	 */
	public static function getTemplate(Configuration $eConfiguration, \Collection $cPoint): array {

		$eConfiguration->expects(['duties']);

		return array_map(function(array $line) use($cPoint) {

			// Une ligne enregistrée avant que les postes ne portent de point n'a pas la clé : la colonne
			// JSON n'a pas été reprise (arbitrage, AMAP pas en production).
			$point = $line['point'] ?? NULL;

			return [
				'name' => $line['name'],
				'places' => $line['places'],
				'point' => ($cPoint->count() > 1 and $point !== NULL and $cPoint->offsetExists($point)) ? $point : NULL
			];

		}, $eConfiguration['duties']);

	}

	/**
	 * La liste du collectif rangée par point pour l'écran des réglages : un point cloné par point de
	 * l'AMAP, dans l'ordre de la saison, chacun portant ses lignes (`duties`). Une ligne se range au
	 * point où elle se tient (`getLinePoint()`), donc une ligne sans point au premier. Un clone et non
	 * le point lu : la même collection sert la page entière.
	 */
	public static function groupTemplate(array $lines, \Collection $cPoint): \Collection {

		$cPointDuty = new \Collection();

		foreach($cPoint as $ePoint) {
			$ePointDuty = clone $ePoint;
			$ePointDuty['duties'] = [];
			$cPointDuty[$ePoint['id']] = $ePointDuty;
		}

		foreach($lines as $line) {

			$ePoint = self::getLinePoint($line, $cPoint);

			if($ePoint->notEmpty()) {
				$cPointDuty[$ePoint['id']]['duties'][] = $line;
			}

		}

		return $cPointDuty;

	}

	/**
	 * Pose sur une distribution qui vient de naître la liste des postes du collectif. C'est l'autre
	 * moitié de R-53 : poser une saison reconduit les permanences au lieu de rendre trente dates nues.
	 *
	 * Appelée date par date depuis `DistributionLib::createCollection()`, qui lit la liste **une fois**
	 * hors de sa boucle : chaque date ne coûte plus que ses `create()`. La recopie de date en date qu'a
	 * connue ce lot jusqu'au 2026-09-21 coûtait deux lectures de plus par date, et surtout propageait
	 * toute correction locale à la saison suivante — le modèle ne dépend plus d'aucune date.
	 */
	public static function copyFromTemplate(Distribution $eDistribution, \Collection $cPoint, array $lines): void {

		foreach(self::selectLines($lines, $cPoint) as $line) {

			self::create(new Duty([
				'distribution' => $eDistribution,
				'point' => self::getLinePointPosed($line, self::getLinePoint($line, $cPoint)),
				'name' => $line['name'],
				'places' => $line['places']
			]));

		}

	}

}
?>
