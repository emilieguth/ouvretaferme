<?php
namespace planning;

/**
 * Ce que le planning apporte à l'accueil d'une structure : les récoltes de la semaine, le pense-bête,
 * les récoltes face aux ventes à venir, et le bilan des récoltes des dernières semaines.
 *
 * Le bloc résume l'écran Récoltes et son interrupteur « Ventes à venir et stock », sans rien calculer
 * à côté : la donnée est celle de `HarvestWeekLib::get()`, qui fait foi pour cet écran (le
 * 2026-10-06). Il vit ici et non dans la paire de `series` parce que `planning` dépend de `series`, et
 * pas l'inverse.
 */
class DashboardLib {

	/** Une ligne par espèce vendue : au-delà, le pied mène à l'écran qui les porte toutes. */
	const int MAX = 6;

	/**
	 * `get()` lit les cultures de la semaine et huit compléments, 14 à 29 requêtes et jusqu'à 34 ms de dev
	 * sur les plus grosses structures (mesuré le 2026-10-06) : le bloc est lourd. Un quart d'heure de cache
	 * laisse une commande ou une récolte saisie paraître dans la demi-journée.
	 */
	const int CACHE = 900;

	/** Les espèces que le bilan nomme, derrière son graphique. */
	const int BILAN_PLANTS = 4;

	/**
	 * Le cumul de l'année bouge avec chaque récolte saisie : une heure de cache, comme le bilan des ventes
	 * (`selling\DashboardLib::BILAN_CACHE`).
	 */
	const int BILAN_CACHE = 3600;

	public static function getBlocks(): array {

		return [
			// Dans « Bilan », au-dessus du graphique des récoltes (`planning-bilan`) depuis L114 (demandé le
			// 2026-10-28) : la semaine en cours, puis les dix passées. Lourd, les récoltes vivant dans la base
			// de la structure. Ouvert aussi à qui analyse la production sans planning (L112), dont l'accueil
			// serait vide sans lui.
			'planning-harvest' => [
				'section' => 'production',
				'column' => \dashboard\DashboardSetting::REVIEW,
				'feature' => 'production',
				'right' => 'canReadHarvest',
				'accept' => ['acceptSeasonPlanned'],
				'cost' => \dashboard\DashboardSetting::HEAVY,
				'position' => 0
			],
			// Le bilan des récoltes de l'année, sous celles de la semaine dont il est le recul. Un bloc et non
			// plus une pièce du poste depuis L161 (décidé le 2026-11-06) : il s'éteint et se déplace comme les
			// autres. Mêmes droits que « Récoltes de la semaine », et lourd pour la même raison.
			'planning-bilan' => [
				'section' => 'production',
				'column' => \dashboard\DashboardSetting::REVIEW,
				'feature' => 'production',
				'right' => 'canReadHarvest',
				'accept' => ['acceptSeasonPlanned'],
				'cost' => \dashboard\DashboardSetting::HEAVY,
				'cache' => self::BILAN_CACHE,
				'position' => 1
			],
			// Juste après les récoltes et avant les interventions de la semaine de `series` (5), comme le
			// pense-bête se range en tête des piles de la Semaine. Lourd : deux lectures sur l'index
			// `(structure, status, week)` de la base de la structure. Pas de `max` : le bloc montre ce que
			// l'écran de la Semaine montre, rien de moins.
			'planning-reminder' => [
				'section' => 'production',
				'column' => \dashboard\DashboardSetting::TODO,
				'shape' => \dashboard\DashboardSetting::NOTE,
				'feature' => 'production',
				'right' => 'canPlanningLimited',
				'accept' => ['acceptSeasonPlanned'],
				'cost' => \dashboard\DashboardSetting::HEAVY,
				'position' => 1
			],
			// Dans « À faire », après les interventions de la semaine : ce qu'il y a à livrer se récolte
			// (retours du 01/11/2026). Les droits sont ceux de l'écran Récoltes et de ses ventes à venir, que
			// le bloc résume. Son pied mène aux ventes : « Récoltes de la semaine » mène déjà aux récoltes.
			'planning-sales' => [
				'section' => 'production',
				'column' => \dashboard\DashboardSetting::TODO,
				'feature' => 'production',
				'right' => ['canPlanningLimited', 'canSelling'],
				'accept' => ['acceptSeasonPlanned'],
				'cost' => \dashboard\DashboardSetting::HEAVY,
				'cache' => self::CACHE,
				'max' => self::MAX,
				'position' => 20
			]
		];

	}

	/**
	 * Le raccourci du planning, en tête de la rangée (L113), sur l'écran où l'accueil du compte mène.
	 * `canProduction` en plus du planning : c'est lui qui lit la fonctionnalité de production.
	 *
	 * Il passe la porte de saison des blocs de production (L128, piste P2 arbitrée le 2026-10-31) : sans
	 * série depuis l'an passé, le planning n'a rien à montrer.
	 */
	public static function getContributions(): array {

		return [
			'planning-shortcut' => [
				'slot' => 'shortcut',
				'icon' => 'calendar-week',
				'section' => 'production',
				'right' => ['canPlanningLimited', 'canProduction'],
				'accept' => ['acceptSeasonPlanned'],
				'position' => 10
			]
		];

	}

	/** `$focus` ne sert qu'à dérouler sur place les listes des récoltes et des ventes (`DashboardSetting::ALL`). */
	public static function load(string $name, \structure\Structure $eStructure, ?string $focus = NULL): ?array {

		$all = ($focus === \dashboard\DashboardSetting::ALL);

		// Les récoltes, les rappels et les interventions vivent dans la base de la structure, que l'accueil ne
		// branche pas.
		\structure\StructureLib::connectDatabase($eStructure);

		return match($name) {
			'planning-harvest' => self::getHarvest($eStructure, $all),
			'planning-bilan' => self::getBilan($eStructure),
			'planning-reminder' => self::getReminders($eStructure),
			'planning-sales' => self::getSales($eStructure, $all)
		};

	}

	/**
	 * La fenêtre « aujourd'hui » comprise : la liste ne montre ainsi que les états que le bloc compte, ce
	 * que le filtre du jour ne sait pas faire (L192b).
	 */
	private static function getSalesQuery(?array $data): string {

		if($data === NULL) {
			return '';
		}

		return '?coming='.$data['days'];

	}

	public static function getUrl(string $name, \structure\Structure $eStructure, ?array $data): string {

		return match($name) {
			// L'écran Récoltes du planning est fermé à qui n'a pas le planning : le pied mène alors à l'onglet
			// Récoltes du plan de culture, qui lit les mêmes récoltes par série, sur la saison en cours, le plan
			// s'ouvrant sinon sur la saison que la structure prépare.
			'planning-harvest' => $eStructure->canPlanningLimited() ?
				HarvestWeekUi::url($eStructure) :
				\structure\StructureUi::urlCultivationSeries($eStructure, \structure\Member::HARVESTING, \Clock::year()),
			// Le bilan de l'année mène à l'analyse des espèces de la même année (L126, demandé le 2026-10-31),
			// et aux récoltes de la semaine pour qui n'a pas le droit d'analyser, qui a alors le planning
			// (`canReadHarvest()`). Un bloc lourd nomme son adresse avant sa donnée : l'année en cours, celle
			// que le bilan lit.
			'planning-bilan' => $eStructure->canAnalyzeProduction() ?
				\structure\StructureUi::urlAnalyzeCultivation($eStructure, $data['year'] ?? \Clock::year(), \structure\Member::PLANT) :
				HarvestWeekUi::url($eStructure),
			// La liste des ventes bornée à la fenêtre du bloc, dont elle montre les ventes (L152). Un bloc lourd
			// différé n'a pas encore sa donnée : son pied mène à la liste entière jusqu'à ce qu'il se charge.
			'planning-sales' => \structure\StructureUi::urlSellingSalesAll($eStructure).self::getSalesQuery($data),
			// Le libellé choisit la cible (L38, A9) : le pense-bête ne s'affiche que dans la Semaine de ce
			// planning (`taskWeek.v.php`), et la Semaine du menu Planning ne le montre pas.
			'planning-reminder' => TaskWeekUi::url($eStructure),
			'planning-shortcut' => TabUi::url($eStructure)
		};

	}

	/**
	 * Le pense-bête de l'accueil. Sans rappel, la liste vide reste un bloc pour qui écrit au
	 * planning : sa ligne d'ajout est le seul endroit de l'accueil où écrire le premier rappel. Pour qui le
	 * lit seulement, `NULL`, et le bloc ne paraît pas.
	 *
	 * Le droit se lit ici et non dans le rendu parce que le socle pose le cadre, son titre et son pied avant
	 * d'appeler `render()` : seul `load()` peut retirer un bloc. La réponse vaut donc pour le membre qui la
	 * demande, ce qu'un cache partagé entre les membres d'une structure ne garderait pas.
	 */
	private static function getReminders(\structure\Structure $eStructure): ?array {

		$reminders = self::getRemindersToday($eStructure);

		if($reminders === [] and $eStructure->canPlanning() === FALSE) {
			return NULL;
		}

		return [
			'reminders' => $reminders
		];

	}

	/**
	 * Le pense-bête de l'accueil (`ReminderLib::getForToday()`) : ce qui reste à faire, et ce qui a été coché
	 * aujourd'hui, barré jusqu'à la fin du jour (FX, décidé le 16/10).
	 *
	 * Le bloc ne regarde pas `viewPlanningReminders`, qui règle l'affichage du pense-bête sur le planning
	 * de chaque membre, pas l'existence des rappels.
	 */
	public static function getRemindersToday(\structure\Structure $eStructure): array {

		$reminders = [];

		$cReminder = ReminderLib::getForToday($eStructure);
		ReminderLib::fillWhen($eStructure, $cReminder);

		foreach($cReminder as $eReminder) {
			$reminders[] = self::getReminder($eReminder);
		}

		return $reminders;

	}

	/**
	 * Un rappel tel que le bloc le rend. `before` dit un rappel resté d'une semaine passée, qui affiche son
	 * jour daté ou sa semaine au lieu du nom court de son jour ; `done`, un rappel coché aujourd'hui ;
	 * `weeks` et `days` portent ce que « Quand » propose quand il se corrige sur place
	 * (`ReminderLib::fillWhen()`).
	 */
	private static function getReminder(Reminder $eReminder): array {

		return [
			'id' => $eReminder['id'],
			'text' => $eReminder['text'],
			'week' => $eReminder['week'],
			'date' => $eReminder['date'],
			'status' => $eReminder['status'],
			'before' => ($eReminder['week'] < \Clock::week()),
			'done' => $eReminder['done'],
			'weeks' => $eReminder['weeks'],
			'days' => $eReminder['days']
		];

	}

	/**
	 * Où un rappel se range dans le bloc après un geste qui a pu le déplacer : le rappel tel que le bloc le
	 * rend, l'identifiant de celui qui le suit, `NULL` en fin de liste, et la liste entière, que la réponse
	 * d'un changement de rang redessine. `NULL` quand le rappel a quitté le bloc, coché un autre jour ou
	 * déplacé dans une semaine à venir.
	 *
	 * @return ?array{reminder: array, next: ?int, reminders: array}
	 */
	public static function getReminderPlace(\structure\Structure $eStructure, Reminder $eReminder): ?array {

		$reminders = self::getRemindersToday($eStructure);

		foreach($reminders as $position => $reminder) {

			if($reminder['id'] === $eReminder['id']) {

				return [
					'reminder' => $reminder,
					'next' => $reminders[$position + 1]['id'] ?? NULL,
					'reminders' => $reminders
				];

			}

		}

		return NULL;

	}

	/**
	 * Ce qui a été récolté cette semaine, unité par unité et espèce par espèce, ce qui l'a été la semaine
	 * passée dans l'unité du chiffre en grand, et le nombre de cultures que le plan met en récolte cette
	 * semaine. Toujours une valeur, jamais `NULL` : une semaine sans récolte saisie le dit et dit ce que
	 * le plan attend, et c'est l'écran de la plupart des structures.
	 *
	 * Le kilo, la botte et l'unité ne se somment jamais l'un avec l'autre : chaque unité a son total. Le
	 * chiffre en grand est celui du kilo quand il y en a, sinon de la première unité récoltée.
	 *
	 * Chaque rang porte de l'espèce ce que sa vignette demande, en tableau : le socle refuse un élément dans
	 * la donnée d'un bloc (`DashboardLib::assertScalars()`), que le rendu reconstruit.
	 */
	private static function getHarvest(\structure\Structure $eStructure, bool $all = FALSE): array {

		$week = \Clock::week();

		$cHarvest = \series\Harvest::model()
			->select([
				'task' => ['plant' => ['name', 'fqn', 'vignette']],
				'unit', 'date',
				'total' => new \Sql('SUM(quantity)', 'float')
			])
			->whereStructure($eStructure)
			->whereWeek($week)
			->group(['task', 'unit', 'date'])
			->getCollection();

		[$totals, $main, $plants] = self::sumHarvest($cHarvest);

		$lines = array_map(fn(array $plant) => [
			'plant' => $plant['plant'],
			'unit' => $plant['unit'],
			'quantity' => round($plant['quantity'], 2),
			'date' => (count($plant['dates']) === 1) ? array_key_first($plant['dates']) : NULL
		], $plants);

		return [
			'main' => $main,
			'totals' => array_map(fn(float $total) => round($total, 2), $totals),
			'plants' => $all ? $lines : array_slice($lines, 0, self::MAX),
			'hidden' => $all ? 0 : max(count($lines) - self::MAX, 0),
			'listed' => ($main === NULL) ? self::countHarvestListed($eStructure, $week) : 0
		];

	}

	/**
	 * Les lignes de l'écran des récoltes de la semaine, une par culture, selon sa règle d'entrée
	 * (`\series\CultivationLib::getForHarvestWeek()`) : celles que le plan met en récolte, celles dont la
	 * fenêtre s'ouvre ou vient de se fermer, et celles récoltées la semaine d'avant. Le pied du bloc
	 * mène à cet écran, qui doit montrer autant de lignes que le bloc en annonce (L152).
	 */
	private static function countHarvestListed(\structure\Structure $eStructure, string $week): int {

		return \series\CultivationLib::getForHarvestWeek($eStructure, $week, properties: [
			'id',
			'series' => ['status']
		])->count();

	}

	/**
	 * Le bilan des récoltes de l'année (L126, demandé le 2026-10-31) : le total de chaque unité du
	 * 1er janvier à aujourd'hui inclus, puis l'unité du chiffre mois par mois jusqu'au mois en cours, et
	 * les premières espèces de l'année, chacune dans son unité, comme le bilan des ventes
	 * (`selling\DashboardLib::getBilan()`).
	 *
	 * Le chiffre en grand est le kilo quand il y en a, sinon la première unité récoltée, comme la carte
	 * de la semaine (`getHarvest()`), et c'est lui seul qui se compare : les unités ne se somment jamais.
	 * La comparaison porte sur la même période de l'an passé, du 1er janvier au même jour, et n'existe que
	 * si la première récolte la permet (`DashboardLib::isComparable()`) et que la structure y récoltait
	 * dans cette unité (`getVariation()` rend `NULL` sur un 0).
	 *
	 * Les espèces de l'unité du chiffre passent devant celles des autres unités : rien ne convertit une
	 * botte en kilos, donc seules des quantités de la même unité se comparent.
	 *
	 * Aucune récolte depuis le 1er janvier rend `NULL` : le bilan ne dit pas qu'on n'a rien récolté.
	 */
	private static function getBilan(\structure\Structure $eStructure): ?array {

		$today = \Clock::date();
		$year = \Clock::year();
		$month = (int)substr($today, 5, 2);

		$byMonth = [];

		foreach(self::applyYield(\series\Harvest::model(), $eStructure)
			->select([
				'month' => new \Sql('MONTH(date)', 'int'),
				'unit',
				'total' => new \Sql('SUM(quantity)', 'float')
			])
			->whereStructure($eStructure)
			->whereDate('BETWEEN', new \Sql(\series\Harvest::model()->format($year.'-01-01').' AND '.\series\Harvest::model()->format($today)))
			->group([new \Sql('MONTH(date)'), 'unit'])
			->getCollection() as $eHarvest) {
			$byMonth[$eHarvest['unit']][$eHarvest['month']] = $eHarvest['total'];
		}

		if($byMonth === []) {
			return NULL;
		}

		$totals = array_map(fn(array $months) => round(array_sum($months), 2), $byMonth);
		$main = array_key_exists(\series\Harvest::KG, $totals) ? \series\Harvest::KG : array_key_first($totals);

		$months = range(1, $month);
		$bars = array_map(fn(int $month) => round($byMonth[$main][$month] ?? 0.0, 2), $months);
		$value = round(array_sum($bars), 2);

		$variation = \dashboard\DashboardLib::isComparable(self::getFirstHarvestedAt($eStructure), $year) ?
			\dashboard\DashboardLib::getVariation($value, self::getHarvestBetween($eStructure, ($year - 1).'-01-01', \dashboard\DashboardLib::getSameDayLastYear($today), $main)) :
			NULL;

		return [
			'year' => $year,
			'main' => $main,
			'value' => $value,
			'totals' => $totals,
			'variation' => $variation,
			'months' => $months,
			'bars' => $bars,
			'plants' => self::getBilanPlants($eStructure, $year.'-01-01', $today, $main)
		];

	}

	/**
	 * Les `BILAN_PLANTS` premières espèces récoltées entre deux jours inclus, une ligne par espèce et par
	 * unité, celles de l'unité du chiffre d'abord, puis de la plus grosse quantité à la plus petite.
	 *
	 * L'espèce est celle de l'intervention : la jointure reste dans la base commune, qui porte les deux
	 * tables, et l'agrégat se fait par espèce en SQL plutôt que par intervention, une grosse structure en
	 * comptant plus de mille sur une année. Seules les espèces retenues se lisent ensuite.
	 */
	private static function getBilanPlants(\structure\Structure $eStructure, string $from, string $to, string $main): array {

		$mHarvest = self::applyYield(\series\Harvest::model(), $eStructure);

		$cHarvest = $mHarvest
			->select([
				'plant' => new \Sql('m2.plant', 'int'),
				'unit',
				'total' => new \Sql('SUM(m1.quantity)', 'float')
			])
			->join(\series\Task::model(), 'm2.id = m1.task')
			->where('m1.structure', $eStructure)
			->where('m1.date', 'BETWEEN', new \Sql($mHarvest->format($from).' AND '.$mHarvest->format($to)))
			->group([new \Sql('m2.plant'), new \Sql('m1.unit')])
			->sort(new \Sql('m1.unit = '.$mHarvest->format($main).' DESC, m1_total DESC'))
			->getCollection(0, self::BILAN_PLANTS);

		$cPlant = \plant\Plant::model()
			->select(['id', 'name', 'fqn', 'vignette'])
			->whereId('IN', $cHarvest->getColumn('plant'))
			->getCollection(index: 'id');

		$plants = [];

		foreach($cHarvest as $eHarvest) {
			$plants[] = [
				'plant' => $cPlant[$eHarvest['plant']]->extracts(['id', 'name', 'fqn', 'vignette']),
				'unit' => $eHarvest['unit'],
				'quantity' => round($eHarvest['total'], 2)
			];
		}

		return $plants;

	}

	/**
	 * Les récoltes d'une semaine, groupées par intervention, unité et jour, réunies par espèce et par
	 * unité, pour la carte de la semaine comme pour le bilan : le total de chaque unité, l'unité du
	 * chiffre en grand (le kilo quand il y en a, sinon la première récoltée), et les espèces de la plus
	 * grosse quantité à la plus petite.
	 *
	 * Le rang compare des quantités d'unités différentes, que rien ne convertit l'une en l'autre : il
	 * dit ce qui a le plus occupé la semaine, et chaque quantité s'affiche dans son unité.
	 */
	private static function sumHarvest(\Collection $cHarvest): array {

		$totals = [];
		$plants = [];

		foreach($cHarvest as $eHarvest) {

			$unit = $eHarvest['unit'];
			$key = $eHarvest['task']['plant']['id'].'-'.$unit;

			$totals[$unit] ??= 0.0;
			$totals[$unit] += $eHarvest['total'];

			$plants[$key] ??= [
				'plant' => $eHarvest['task']['plant']->extracts(['id', 'name', 'fqn', 'vignette']),
				'unit' => $unit,
				'quantity' => 0.0,
				'dates' => []
			];

			$plants[$key]['quantity'] += $eHarvest['total'];
			$plants[$key]['dates'][$eHarvest['date']] = TRUE;

		}

		$main = array_key_exists(\series\Harvest::KG, $totals) ? \series\Harvest::KG : array_key_first($totals);

		usort($plants, fn(array $plant1, array $plant2) => $plant2['quantity'] <=> $plant1['quantity']);

		return [$totals, $main, $plants];

	}

	/** La première récolte de la structure, toutes unités confondues, ou `NULL` si elle n'a rien récolté. */
	private static function getFirstHarvestedAt(\structure\Structure $eStructure): ?string {

		return \series\Harvest::model()
			->select(['first' => new \Sql('MIN(date)')])
			->whereStructure($eStructure)
			->get()['first'];

	}

	private static function getHarvestBetween(\structure\Structure $eStructure, string $from, string $to, string $unit): float {

		$mHarvest = self::applyYield(\series\Harvest::model(), $eStructure);

		return round($mHarvest
			->whereStructure($eStructure)
			->whereDate('BETWEEN', new \Sql($mHarvest->format($from).' AND '.$mHarvest->format($to)))
			->whereUnit($unit)
			->getValue(new \Sql('COALESCE(SUM(quantity), 0)', 'float')), 2);

	}

	/**
	 * Écarte du bilan de l'année les récoltes posées sur un calibre qui ne compte pas dans le rendement,
	 * comme le fait l'analyse des espèces vers laquelle il mène (`\series\TaskLib::getHarvestedBySeries()`) :
	 * les deux disent alors le même total pour la même année. La carte de la semaine les garde, son pied
	 * menant aux interventions, où chaque récolte se lit avec son calibre.
	 *
	 * Le calibre est celui de l'intervention, qui vit dans la même base commune que la récolte.
	 */
	private static function applyYield(\series\HarvestModel $mHarvest, \structure\Structure $eStructure): \series\HarvestModel {

		$sizesWithoutYield = \series\TaskLib::getSizesWithoutYield($eStructure);

		if($sizesWithoutYield === []) {
			return $mHarvest;
		}

		return $mHarvest->where('NOT '.new \series\TaskModel()
			->where('s1.id', new \Sql('m1.task'))
			->whereHarvestSize('IN', $sizesWithoutYield)
			->existsSql());

	}

	/**
	 * Oublie le bilan des récoltes de l'année de `$eUser`, que l'accueil garde `BILAN_CACHE` secondes,
	 * alors que la carte de la semaine se relit à chaque affichage : sans lui, une récolte du jour
	 * paraîtrait dans la semaine et manquerait à l'année (L152).
	 */
	public static function forgetBilan(\structure\Structure $eStructure, \user\User $eUser): void {

		\Cache::redis()->delete(\dashboard\DashboardLib::getCacheKey('planning-bilan', $eStructure, $eUser));

	}

	/**
	 * Oublie le bloc des ventes à venir de `$eUser`, que l'accueil garde `CACHE` secondes : une fenêtre
	 * changée se voit au rechargement suivant, et non à l'expiration.
	 */
	public static function forgetSales(\structure\Structure $eStructure, \user\User $eUser): void {

		\Cache::redis()->delete(\dashboard\DashboardLib::getCacheKey('planning-sales', $eStructure, $eUser));

	}

	/**
	 * Les espèces de la semaine qui ont des ventes à livrer dans la fenêtre du membre
	 * (`viewPlanningSalesDays`), chacune avec ce qui est à livrer, ce qui est en stock et ce qui a été
	 * récolté cette semaine, et la fenêtre elle-même, que le jeton du bloc change (L106). `NULL` quand aucune
	 * espèce n'a de vente dans la fenêtre, sauf pour un membre dont une fenêtre plus large en a : le bloc reste
	 * alors, vide, avec son jeton.
	 *
	 * `canSelling()`, la garde des ventes, est dans la déclaration et non ici : lu dans `load()`, il ne
	 * jouerait qu'après la pose de la cellule différée.
	 *
	 * `prepareSales()` rapproche par l'espèce seule et pose les mêmes chiffres sur toutes les séries d'une
	 * espèce : la vente et le stock se prennent donc sur la première culture de l'espèce, jamais cumulés. Le
	 * récolté, lui, est propre à chaque culture, et s'additionne unité par unité, jamais d'une unité à
	 * l'autre. Aucune soustraction entre vente et récolte : leurs unités ne sont pas les mêmes.
	 *
	 * Les unités de vente partent au cache en tableau et non en `Unit`, ce que `load()` ne rend jamais.
	 */
	private static function getSales(\structure\Structure $eStructure, bool $all = FALSE): ?array {

		// Un membre de l'équipe qui visite la structure n'en est pas membre : il lit la fenêtre par défaut.
		$eMember = $eStructure->getMember();
		$days = $eMember->empty() ?
			\structure\Member::model()->getDefaultValue('viewPlanningSalesDays') :
			$eMember['viewPlanningSalesDays'];

		$plants = self::getSalesPlants($eStructure, $days);
		$choose = $eMember->notEmpty();

		// Le bloc porte le jeton qui change la fenêtre : il ne se tait que si la plus large n'a rien non plus,
		// sans quoi un membre qui choisit une fenêtre vide perdrait le jeton qui la rouvre.
		if(
			$plants === [] and (
				$choose === FALSE or
				$days === max(PlanningSetting::SALES_DAYS) or
				self::getSalesPlants($eStructure, max(PlanningSetting::SALES_DAYS)) === []
			)
		) {
			return NULL;
		}

		return [
			'days' => $days,
			'choose' => $choose,
			'end' => date('Y-m-d', \Clock::shift('+'.$days.' days')),
			'plants' => $all ? array_values($plants) : array_slice(array_values($plants), 0, self::MAX),
			'hidden' => $all ? 0 : max(count($plants) - self::MAX, 0)
		];

	}

	/** Les espèces qui ont des ventes à livrer d'ici `$days` jours, par espèce. */
	private static function getSalesPlants(\structure\Structure $eStructure, int $days): array {

		$cCultivation = HarvestWeekLib::get($eStructure, \Clock::week(), $days);

		$plants = [];

		foreach($cCultivation as $eCultivation) {

			$plant = $eCultivation['plant']['id'];

			if($eCultivation['sales']['sold'] === []) {
				continue;
			}

			$plants[$plant] ??= [
				'plant' => $eCultivation['plant']->extracts(['id', 'name', 'fqn', 'vignette']),
				'sold' => self::getUnitValues($eCultivation['sales']['sold']),
				'stock' => self::getUnitValues($eCultivation['sales']['stock']),
				'harvested' => []
			];

			foreach($eCultivation['harvestedWeek'] as $unit => $quantity) {
				$plants[$plant]['harvested'][$unit] ??= 0.0;
				$plants[$plant]['harvested'][$unit] += $quantity;
			}

		}

		return $plants;

	}

	private static function getUnitValues(array $byUnit): array {

		return array_map(fn(array $entry): array => [
			'value' => $entry['value'],
			'unit' => $entry['unit']->empty() ? NULL : $entry['unit']->extracts(['singular', 'plural', 'short'])
		], array_values($byUnit));

	}

}
?>
