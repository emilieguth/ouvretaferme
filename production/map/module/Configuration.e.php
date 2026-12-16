<?php
namespace map;

class Configuration extends ConfigurationElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'structure' => \structure\StructureElement::getSelection(),
		];

	}

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canRead();

	}

	public function canWrite(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	public function isSeasonValid(int $season): bool {

		$this->expects(['seasonFirst', 'seasonLast']);

		return (
			$season >= $this->getFirstValidSeason() and
			$season <= $this->getLastValidSeason()
		);

	}

	public function getFirstValidSeason(): int {

		$this->expects(['seasonFirst']);

		return $this['seasonFirst'] - \structure\StructureSetting::CALENDAR_LIMIT;

	}

	public function getLastValidSeason(): int {

		$this->expects(['seasonLast']);

		return $this['seasonLast'] + \structure\StructureSetting::CALENDAR_LIMIT;

	}

	public function validateSeason(mixed $season): self {

		if($this->checkSeason($season) === FALSE) {
			throw new \NotExpectedAction($this);
		}

		return $this;

	}

	public function getSeasons(): array {

		$this->expects(['seasonFirst', 'seasonLast']);

		$seasons = [];
		for($season = $this['seasonLast']; $season >= $this['seasonFirst']; $season--) {
			$seasons[] = $season;
		}
		return $seasons;

	}

	public function checkSeason(mixed $season): bool {

		$this->expects(['seasonFirst', 'seasonLast']);

		return ($season >= $this['seasonFirst'] and $season <= $this['seasonLast']);

	}

	/**
	 * La dernière saison qu'une structure peut ouvrir : dix ans après l'année en cours. Le menu des saisons ne propose pas
	 * d'aller au-delà, et les requêtes qui ajoutent une saison la tiennent elles-mêmes (`ConfigurationLib::updateSeasonLast()`).
	 */
	public static function getSeasonMax(): int {
		return \Clock::year() + 10;
	}

	/**
	 * Une saison que la structure n'a pas encore et qu'elle peut ouvrir : après la dernière, jusqu'au plafond. La création
	 * d'une série l'ajoute alors à l'enregistrement (`series\SeriesLib::createWithCultivations()`).
	 */
	public function checkSeasonAdd(int $season): bool {

		$this->expects(['seasonLast']);

		return ($season > $this['seasonLast'] and $season <= self::getSeasonMax());

	}

	/**
	 * La saison qu'un formulaire de création envoie pendant la saisie : une saison créée, ou celle que la frise demande et
	 * que l'enregistrement ajoutera, quand `$add` dit que l'utilisateur peut l'ajouter (`series\Series::canAddSeason()`).
	 */
	public function validateSeasonOpen(mixed $season, bool $add): self {

		if(
			$this->checkSeason($season) === FALSE and
			($add === FALSE or $this->checkSeasonAdd((int)$season) === FALSE)
		) {
			throw new \NotExpectedAction($this);
		}

		return $this;

	}

	public function getRotationSeasons(int $lastSeason): array {

		$this->expects(['rotationYears', 'seasonFirst']);

		$seasons = [];
		for($season = $lastSeason; $season >= $this['seasonFirst'] and count($seasons) < $this['rotationYears']; $season--) {
			$seasons[] = $season;
		}

		return $seasons;

	}

	/**
	 * Les douze mois de la saison, de janvier à décembre, sur lesquels s'ouvrent le plan de culture et l'assolement de
	 * toutes les structures, depuis que la période n'est plus un réglage (décidé le 2026-12-06). `calendarMonthStart`,
	 * `calendarMonthStop` et `calendarMonths` ne sont pas des colonnes : seuls les calendriers construits par le code les
	 * portent, celui-ci, l'axe de trente-six mois (`series\PlaceUi::getCalendarContinuous()`) et la comparaison entre
	 * structures. `getCalendarStartDay()` et `getCalendarStopDay()` ne se lisent que sur eux.
	 */
	public static function getCalendarSeason(): Configuration {

		return new Configuration([
			'calendarMonthStart' => NULL,
			'calendarMonthStop' => NULL,
			'calendarMonths' => 12,
		]);

	}

	public function getCalendarStartDay(int $season): string {
		return $this['calendarMonthStart'] ? ($season - 1).'-'.sprintf('%02d', $this['calendarMonthStart']).'-01' : $season.'-01-01';
	}

	public function getCalendarStopDay(int $season): string {

		if($this['calendarMonthStop']) {

			$date = new \DateTime(($season + 1).'-'.$this['calendarMonthStop'].'-01');
			$date->modify('last day of this month');

			return $date->format('Y-m-d');

		} else {
			return $season.'-12-31';
		}

	}

	/**
	 * Le jeton de l'adresse de la page publique de la scène (`/ferme/<structure>/3d/<jeton>`), tiré à chaque ouverture : un lien donné avant une
	 * fermeture ne rouvre jamais la page.
	 */
	public static function getNewSceneToken(): string {
		return bin2hex(random_bytes(15));
	}

	/**
	 * Le plan de culture d'une saison propose de reprendre les séries annuelles de la précédente du 1er octobre de la
	 * saison précédente au 31 mars de la saison, tant que la structure ne l'a pas ignorée (décidé le 2026-12-12) : en
	 * dehors, aucune saison ne le propose.
	 */
	public function acceptImportAnnual(int $season): bool {

		$this->expects(['seriesImportIgnored']);

		if(in_array($season, $this['seriesImportIgnored'], TRUE)) {
			return FALSE;
		}

		$today = \Clock::date();

		return (
			$today >= ($season - 1).'-10-01' and
			$today <= $season.'-03-31'
		);

	}

	public function acceptShareScene(): bool {

		$this->expects(['structure']);

		return MapSetting::isScenePublicEnabled($this['structure']);

	}

	public function assertShareScene(): bool {
		return $this->canWrite() and $this->acceptShareScene();
	}

	public function acceptOpenScene(): bool {

		$this->expects(['sceneToken']);

		return ($this['sceneToken'] === NULL);

	}

	public function acceptCloseScene(): bool {

		$this->expects(['sceneToken']);

		return ($this['sceneToken'] !== NULL);

	}

	/**
	 * La page publique se montre au visiteur, qui n'a aucun droit à faire valoir : seul l'état en décide. Une structure close, ou
	 * qui a retiré la production, n'a plus de plan à montrer, et le drapeau refermé ferme la page sans lui ôter son jeton.
	 */
	public function acceptScenePublic(): bool {

		$this->expects(['sceneToken', 'structure' => ['status']]);

		return (
			$this['sceneToken'] !== NULL and
			$this['structure']['status'] === \structure\Structure::ACTIVE and
			$this['structure']->hasFeatureProduction() and
			$this->acceptShareScene()
		);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('rotationExclude')
			->addAfterCast('owned', function(mixed &$plants): bool {

				$this->expects(['structure']);

				$plants = (array)($plants ?? []);

				$plants = \plant\Plant::model()
					->select('id')
					->whereId('IN', $plants)
					->whereStructure($this['structure'])
					->getColumn('id');

				return TRUE;

			});

		$l->property('defaultBedWidth')
			->addAfterCheck('size', fn(?int $defaultBedWidth): bool => ($defaultBedWidth === NULL or $defaultBedWidth >= 5));

	}

}
?>
