<?php
namespace structure;

class Member extends MemberElement {

	const YIELD_EXPECTED = 'yieldExpected';
	const YIELD = 'yield';
	const HARVESTED = 'harvested';
	const SALES = 'sales';
	const WORKED = 'worked';
	const OTHER_SEASONS = 'otherSeasons';
	const OTHER_TASKS = 'otherTasks';
	const NO_NAME = 'noName';

	/**
	 * Les colonnes que l'écran Séries du plan de culture sait montrer, dans l'ordre où il les pose : deux lignes sous le nom
	 * de la série, puis les chiffres. `viewSeriesColumns` en garde une partie, NULL valant celles d'avant la console d'affichage.
	 * Les saisons voisines ne sont pas une colonne mais des lignes, celles de la saison d'avant et de celle d'après autour
	 * des séries de chaque espèce : le réglage est gardé avec les colonnes, dans le même menu. Les autres interventions
	 * non plus, des petits points sur la frise de chaque série, dont les actions se gardent à part (`viewSeriesActions`,
	 * `SERIES_ACTIONS_MAX` au plus). Le nom
	 * de la série se garde à l'envers, par `NO_NAME` quand il est caché : les réglages enregistrés avant l'interrupteur le
	 * montrent sans reprise.
	 */
	const SERIES_COLUMNS = [self::NO_NAME, self::VARIETY, self::SOIL, self::LENGTH, self::AREA, self::HARVESTED, self::TOTAL, self::YIELD, self::YIELD_EXPECTED, self::SALES, self::WORKED, self::OTHER_SEASONS, self::OTHER_TASKS];
	const SERIES_COLUMNS_DEFAULT = [self::VARIETY, self::LENGTH];

	// Le détail des séries, que Séries, Récoltes et Temps de travail montrent pareil (décidé le 2026-12-05)
	const SERIES_LINES = [self::NO_NAME, self::VARIETY, self::SOIL];

	/**
	 * Ce que Séries montre à une adhésion neuve, et ce que rend le retour à la vue d'origine d'une adhésion qui a réglé
	 * l'écran (`getSeriesColumnsOrigin()`) : le nom de la série caché, les variétés à sa place (décidé le 2026-12-05),
	 * puis l'assolement (décidé le 2026-12-13). Il s'écrit à la création de l'adhésion, parce que NULL garde le sens de
	 * `SERIES_COLUMNS_DEFAULT` pour les membres qui n'ont jamais réglé l'écran, et une adhésion déjà posée garde la vue
	 * qu'elle a reçue.
	 */
	const SERIES_COLUMNS_CREATE = [self::NO_NAME, self::VARIETY, self::SOIL, self::LENGTH];

	// Ce que reçoit une adhésion créée du 2026-12-05 au 2026-12-13, sans l'assolement : elle reste sa propre origine
	const SERIES_COLUMNS_CREATE_BEFORE = [self::NO_NAME, self::VARIETY, self::LENGTH];

	// Les autres interventions que Séries montre sur la frise : au-delà, leurs points ne se distinguent plus
	const SERIES_ACTIONS_MAX = 3;

	/**
	 * Le seul filtre des colonnes, à l'écriture comme à la lecture : une valeur inconnue tombe, un doublon aussi, et
	 * l'ordre redevient celui de l'écran, quel que soit celui de l'adresse.
	 */
	public static function filterSeriesColumns(?array $columns): array {

		if($columns === NULL) {
			return self::SERIES_COLUMNS_DEFAULT;
		}

		return array_values(array_intersect(self::SERIES_COLUMNS, $columns));

	}

	/**
	 * La vue où mène le retour à l'origine de Séries. Une adhésion qui n'a jamais réglé l'écran (NULL) y est déjà : le
	 * lien reste caché et son écran ne change pas avec la vue neuve (décidé le 2026-12-05). Une adhésion qui a reçu la
	 * vue d'avant l'assolement, sans y toucher, y est aussi (décidé le 2026-12-13).
	 */
	public static function getSeriesColumnsOrigin(?array $columns): array {

		// Le lien de cette adhésion écrit en clair la vue de NULL : la suivre ne doit pas la faire passer à la vue neuve
		if($columns === NULL or self::filterSeriesColumns($columns) === self::SERIES_COLUMNS_DEFAULT) {
			return self::SERIES_COLUMNS_DEFAULT;
		}

		if(self::filterSeriesColumns($columns) === self::SERIES_COLUMNS_CREATE_BEFORE) {
			return self::SERIES_COLUMNS_CREATE_BEFORE;
		}

		return self::SERIES_COLUMNS_CREATE;

	}

	/**
	 * Les vues de Ouvretaferme du plan de culture que le membre a masquées : une valeur inconnue tombe, un doublon aussi,
	 * et Séries, qui ne se masque pas.
	 */
	public static function filterSeriesHidden(?array $displays): array {

		if($displays === NULL) {
			return [];
		}

		return array_values(array_intersect([self::HARVESTING, self::WORKING_TIME], $displays));

	}

	/**
	 * Les colonnes de chiffres que Récoltes et Temps de travail savent montrer, dans l'ordre de `SERIES_COLUMNS`. Leur
	 * colonne clé, la frise de récolte et les tâches chronophages, est toujours dessinée et ne se règle pas, et le détail
	 * des séries (`SERIES_LINES`) est celui de Séries.
	 */
	public static function getSeriesTableColumns(string $display): array {

		return match($display) {
			self::HARVESTING => [self::AREA, self::HARVESTED, self::TOTAL, self::YIELD, self::YIELD_EXPECTED],
			self::WORKING_TIME => [self::AREA, self::HARVESTED, self::WORKED],
		};

	}

	/**
	 * Récoltes et Temps de travail s'ouvrent sur toutes leurs colonnes de chiffres.
	 */
	public static function getSeriesTableDefault(string $display): array {
		return self::getSeriesTableColumns($display);
	}

	/**
	 * Les colonnes de chiffres de Récoltes ou de Temps de travail que le membre a gardées (`viewSeriesTables`), refiltrées
	 * sur celles que le tableau sait montrer. Un tableau qu'il n'a jamais réglé prend ses réglages par défaut. Une variété
	 * ou un assolement qu'un tableau gardait avant que le détail des séries soit commun aux trois écrans tombe ici.
	 */
	public static function filterSeriesTable(string $display, ?array $tables): array {

		// Une clé par tableau réglé : l'absence est l'état de qui n'a jamais touché au panneau
		$columns = $tables[$display] ?? NULL;

		if($columns === NULL) {
			return self::getSeriesTableDefault($display);
		}

		return array_values(array_intersect(self::getSeriesTableColumns($display), $columns));

	}

	/**
	 * Ce que montre Récoltes ou Temps de travail : le détail des séries de `viewSeriesColumns`, commun aux trois écrans du
	 * plan de culture (décidé le 2026-12-05), puis les colonnes de chiffres du tableau, dans l'ordre de `SERIES_COLUMNS`.
	 */
	public static function getSeriesTable(string $display, array $seriesColumns, ?array $tables): array {

		$columns = array_merge(array_intersect(self::SERIES_LINES, $seriesColumns), self::filterSeriesTable($display, $tables));

		return array_values(array_intersect(self::SERIES_COLUMNS, $columns));

	}

	public static function getSelection(): array {

		return [
			'user' => [
				'name' => new \Sql('IF(firstName IS NULL, lastName, CONCAT(firstName, " ", lastName))'),
				'email', 'firstName', 'lastName', 'visibility', 'vignette', 'status', 'createdAt'
			],
			'role' => fn($e) => RoleLib::ask($e['role'], $e['structure']),
		] + parent::getSelection();

	}

	public function isAdmin(): bool {

		return (
			$this->notEmpty() and
			$this['role']['admin']
		);

	}

	/**
	 * L'adhésion dont les droits viennent de `StructureSetting::$visitorUsers` (`MemberLib::getVisitor()`) : sans ligne
	 * en base pour un compte qui n'est pas membre, une copie de sa ligne au rôle prêté pour un membre d'un rôle moindre.
	 * Ce qui tient à la ligne elle-même se lit par `exists()`.
	 */
	public function isVisitor(): bool {

		return (
			$this->notEmpty() and (
				$this->exists() === FALSE or
				($this['isElevated'] ?? FALSE)
			)
		);

	}

	public function isStaff(): bool {

		return (
			$this->notEmpty() and
			$this['role']->isStaff()
		);

	}

	public function isProducer(): bool {

		return (
			$this->notEmpty() and
			$this['role']->isProducer()
		);

	}

	/**
	 * Les notes de la structure se lisent par qui tient le planning, consulte les cultures ou gère les
	 * ventes (décidé le 2026-11-15). Un administrateur aussi, `isRole()` répondant oui à tout pour lui.
	 */
	public function isNoteReader(): bool {

		return (
			$this->isRole('planning', Role::LIMITED) or
			$this->isRole('planning', Role::FULL) or
			$this->isRole('productionObserve') or
			$this->isRole('selling')
		);

	}

	// Sous un jeton de l'API, les colonnes du rôle borné portent déjà ce qu'un administrateur garde
	// (`RoleLib::restrictByScopes()`) : `admin` n'y ouvre pas les droits que les scopes ont fermés.
	public function isRole(string $property, mixed $expected = TRUE): bool {

		return (
			$this->notEmpty() and (
				($this['role']['admin'] and $this['role']->isBounded() === FALSE) or
				$this['role'][$property] === $expected
			)
		);

	}

	/**
	 * Une personne de l'équipe à qui l'on a retiré tout rôle : son adhésion reste, sortie et sans rôle, tant qu'elle
	 * est dans l'équipe (`MemberLib::deleteInternal()`), et l'accès se redonne par une invitation.
	 */
	public function isRevoked(): bool {

		$this->expects(['status', 'role']);

		return (
			$this['status'] === self::OUT and
			$this['role']->empty()
		);

	}

	public function acceptInvite(): bool {

		return (
			$this->isRevoked() === FALSE and
			$this['role']->isGhost()
		);

	}

	public function acceptFavorite(): bool {

		$this->expects(['structure' => ['type']]);

		return $this['structure']->acceptFavorite();

	}

	/**
	 * Le rôle se retire d'une adhésion qui en donne un, l'adhésion sortie ne portant plus d'accès à retirer.
	 */
	public function acceptDelete(): bool {

		$this->expects(['status']);

		return ($this['status'] === self::IN);

	}

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canWrite();

	}

	public function canWrite(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	/**
	 * Changer le rôle d'un membre ou le retirer de l'équipe demande d'administrer la structure
	 * (`Structure::canAdminister()`) : à l'écran, cela revient à `canWrite()`, et sous un jeton de l'API, qui gère y
	 * garde la gestion sans l'administration (décidé le 2026-11-30). Les routes d'écriture de l'API ajoutent ce droit
	 * au geste.
	 */
	public function canAdminister(): bool {

		$this->expects(['structure']);
		return $this['structure']->canAdminister();

	}

	// La fiche d'un membre se lit par qui gère la structure et, dans un réseau, par toute son équipe : le conseiller
	// suit les personnes du réseau (`network\Person::canRead()`) sans en gérer les accès, que la fiche lui cache.
	public function canShow(): bool {

		$this->expects(['structure' => ['type', 'communityType']]);

		return (
			$this->canWrite() or
			(
				$this['structure']->isNetwork() and
				$this['structure']->getMember()->isStaff()
			)
		);

	}

	public function canSelf(): bool {

		$this->expects(['structure']);
		return $this['structure']->getMember()->is($this);

	}

	public function canUpdateRole(): bool {

		$this->expects(['user', 'structure', 'role']);
		$eUserOnline = \user\ConnectionLib::getOnline();

		return (
			$this->canWrite() and
			$this['role']->isGhost() === FALSE and
			$eUserOnline->notEmpty() and
			($eUserOnline->is($this['user']) === FALSE)
		);

	}

	/**
	 * Le rôle d'une adhésion sortie ne se change pas : il se redonne par une invitation, qui la fait entrer.
	 */
	public function acceptUpdateRole(): bool {

		$this->expects(['status', 'structure' => ['type']]);

		return (
			$this['structure']->isAmap() === FALSE and
			$this['status'] === self::IN
		);

	}

	public function assertUpdateRole(): bool {
		return ($this->acceptUpdateRole() and $this->canUpdateRole());
	}

	public static function properties(\PropertyList $l): void {

		$l->property('role')
			->addAfterCheck('known', function(Role $eRole): bool {

				$this->expects(['cRole']);

				return $this['cRole']->offsetExists($eRole['id']);

			})
			// Le rangement ne vit pas sur Member mais dans Section.users : c'est le seul endroit
			// où le rôle peut le refuser avant que ModulePage ne l'écrive.
			->addAfterCheck('staff', function(Role $eRole, \PropertyList $l): bool {

				return (
					$this['cRole'][$eRole['id']]->isStaff() === FALSE or
					($l->input['sections'] ?? []) === []
				);

			});

		$l->property('notifications')
			->addAfterCheck('type', function(array $notifications): bool {

				// Les réglages de notification, type par type, que `notification\NotificationLib`
				// compose et que le schéma json accepte tels quels : le module ne connaît pas ces
				// types, il refuse seulement ce qui n'associe pas une chaîne à une chaîne.
				foreach($notifications as $type => $value) {

					if(is_string($type) === FALSE or is_string($value) === FALSE) {
						return FALSE;
					}

				}

				return TRUE;

			});

		$l->property('status')
			->addAfterCheck('can', function(string $status): bool {

				$this->expects(['role']);

				return $this['role']->isGhost();

			});

		// L'ordre du planning, les interventions suivies sur l'accueil et celles que Séries montre sur la frise sont
		// des listes d'ids d'actions de la même structure, sans doublon : une seule règle, posée sur les trois.
		$actions = function(?array $order): bool {

			if($order === NULL) {
				return TRUE;
			}

			$this->expects(['cAction']);

			foreach($order as $action) {

				if(is_int($action) === FALSE or $this['cAction']->offsetExists($action) === FALSE) {
					return FALSE;
				}

			}

			return count(array_unique($order)) === count($order);

		};

		$l->property('viewPlanningOrder')
			->addAfterCheck('actions', $actions);

		$l->property('viewSeriesColumns')
			->addAfterCheck('columns', fn(?array $columns): bool => (
				$columns === NULL or
				$columns === self::filterSeriesColumns($columns)
			));

		$l->property('viewSeriesActions')
			->addAfterCheck('actions', $actions)
			->addAfterCheck('max', fn(?array $actions): bool => $actions === NULL or count($actions) <= self::SERIES_ACTIONS_MAX);

		$l->property('viewSeriesHidden')
			->addAfterCheck('displays', fn(?array $displays): bool => (
				$displays === NULL or
				$displays === self::filterSeriesHidden($displays)
			));

		// Les réglages de Récoltes et de Temps de travail, une liste par tableau
		$l->property('viewSeriesTables')
			->addAfterCheck('tables', function(?array $tables): bool {

				if($tables === NULL) {
					return TRUE;
				}

				foreach($tables as $display => $columns) {

					if(
						in_array($display, [self::HARVESTING, self::WORKING_TIME], TRUE) === FALSE or
						is_array($columns) === FALSE or
						$columns !== self::filterSeriesTable($display, $tables)
					) {
						return FALSE;
					}

				}

				return TRUE;

			});

		$l->property('viewDashboardActions')
			->addAfterCheck('actions', $actions);

		// Les outils de la Boite à outils épinglés au menu, dans l'ordre où le membre les a épinglés. Seul
		// un outil ajouté se juge : la liste garde un outil fermé depuis (`\toolbox\ToolboxSetting::isOpen()`),
		// qui ne compte pas dans le plafond, et un retrait ne se refuse pas.
		// L'ouverture d'un outil se juge sur la personne connectée : la liste ne se construit que par son
		// propre membre, depuis l'étoile.
		$l->property('viewToolboxFavorites')
			->addAfterCheck('tools', function(?array $tools): bool {

				if($tools === NULL) {
					return TRUE;
				}

				$toolsKnown = \toolbox\ToolboxSetting::TOOLS;

				if(
					array_is_list($tools) === FALSE or
					array_all($tools, fn(mixed $tool) => in_array($tool, $toolsKnown, TRUE)) === FALSE
				) {
					return FALSE;
				}

				return count(array_unique($tools)) === count($tools);

			})
			->addAfterCheck('closed', function(?array $tools): bool {

				$this->expects(['structure', 'viewToolboxFavorites']);

				$toolsAdded = array_diff($tools ?? [], $this['viewToolboxFavorites'] ?? []);

				return array_all($toolsAdded, fn(string $tool) => \toolbox\ToolboxSetting::isOpen($this['structure'], $tool));

			})
			->addAfterCheck('tooMany', function(?array $tools): bool {

				$this->expects(['structure', 'viewToolboxFavorites']);

				if(array_diff($tools ?? [], $this['viewToolboxFavorites'] ?? []) === []) {
					return TRUE;
				}

				$toolsOpen = array_filter($tools, fn(string $tool) => \toolbox\ToolboxSetting::isOpen($this['structure'], $tool));

				return count($toolsOpen) <= \toolbox\ToolboxSetting::FAVORITES_MAX;

			});

		// Un jeton par groupe de la recherche (`TabUi::getSearchGroups()`), l'omnibox du planning n'en posant pas plus.
		$l->property('viewPlanningSearch')
			// Le navigateur poste les jetons en texte JSON, que le cast du schéma (`array`) envelopperait sans le lire.
			->replaceCast(function(mixed &$value): bool {

				if($value === NULL or $value === '') {
					$value = NULL;
					return TRUE;
				}

				if(is_array($value)) {
					return TRUE;
				}

				if(is_string($value) === FALSE) {
					return FALSE;
				}

				$value = json_decode($value, TRUE);

				return is_array($value);

			})
			->addAfterCheck('tokens', function(?array $tokens): bool {

				if($tokens === NULL) {
					return TRUE;
				}

				if(array_is_list($tokens) === FALSE or count($tokens) > count(\planning\TaskSearchLib::GROUPS)) {
					return FALSE;
				}

				$groups = [];

				foreach($tokens as $token) {

					if(
						is_array($token) === FALSE or
						array_is_list($token) === FALSE or
						count($token) !== 3 or
						in_array($token[0], \planning\TaskSearchLib::GROUPS, TRUE) === FALSE or
						is_string($token[1]) === FALSE or
						is_string($token[2]) === FALSE or
						mb_strlen($token[1]) > 200 or
						mb_strlen($token[2]) > 200
					) {
						return FALSE;
					}

					$groups[] = $token[0];

				}

				return count(array_unique($groups)) === count($groups);

			});

		$l->property('viewPlanningSalesDays')
			->addAfterCheck('days', fn(int $days): bool => in_array($days, \planning\PlanningSetting::SALES_DAYS, TRUE));

	}

}
?>