<?php
namespace work;

class RoutineLib extends ToolCrud {

	// Une dose de produit de traitement se donne par hectare, en poids ou en volume. Les autres unités
	// du catalogue (L/hL, g/m²…) se convertissent à la saisie.
	const PHYTO_UNITS = ['kg/ha', 'L/ha'];

	public static function list(): array {

		return [
			'fertilizer' => [ // Apports en éléments nutritifs pour les intrant
				'action' => ACTION_FERTILISATION,
				'standalone' => TRUE,
				'check' => fn(array $values) => self::checkFertilizer($values),
			],
			'tray' => [ // Dimensionnement des plaques de semis
				'action' => ACTION_SEMIS_PEPINIERE,
				'standalone' => FALSE,
				'check' => fn(array $values) => self::checkTray($values),
			],
			'phyto' => [ // Produit de traitement, avec sa dose et son volume de bouillie par défaut
				'action' => ACTION_TRAITEMENT,
				'standalone' => TRUE,
				'check' => fn(array $values) => self::checkPhyto($values),
			],
			'sprayer' => [ // Contenance de la cuve d'un pulvérisateur
				'action' => ACTION_TRAITEMENT,
				'standalone' => FALSE,
				'check' => fn(array $values) => self::checkSprayer($values),
			],
		];

	}

	public static function exists(string $name): bool {
		return array_key_exists($name, self::list());
	}

	public static function get(string $name): array {
		return self::list()[$name] ?? throw new \Exception('Unknown routine "'.$name.'"');
	}

	public static function getByStandalone(bool $standalone): array {
		return array_filter(self::list(), fn($properties) => ($properties['standalone'] === $standalone));
	}

	public static function getProducts(): array {
		return array_keys(self::getByStandalone(TRUE));
	}

	public static function getProductByAction(\work\Action $eAction): ?string {
		return array_key_first(self::getByAction($eAction, TRUE));
	}

	public static function getByAction(\work\Action $eAction, ?bool $standalone = NULL): array {

		if($eAction->empty()) {
			return [];
		}

		$eAction->expects(['fqn']);

		return array_filter(self::list(), fn($properties) => (
			$eAction['fqn'] === $properties['action'] and
			($standalone === NULL or $properties['standalone'] === $standalone)
		));

	}

	public static function checkFertilizer(array $values): array {

		$mask = ['float32', 'min' => 0.1, 'max' => NULL, 'null' => TRUE];

		$check = function($value) use($mask) {
			if($value === NULL) {
				return NULL;
			} else {
				return \Filter::check($mask, $value) ? (float)$value : NULL;
			}
		};

		return [
			'n' => $check($values['n'] ?? NULL),
			'p' => $check($values['p'] ?? NULL),
			'k' => $check($values['k'] ?? NULL),
			'mgo' => $check($values['mgo'] ?? NULL)
		];

	}

	/**
	 * Ce que le catalogue dit du produit (fonctions, formulation, mention AB) se relit depuis l'AMM
	 * et ne se poste pas. Un produit sans AMM est une préparation absente du catalogue, saisie à la
	 * main. La dose est par hectare, en kg ou en L selon la formulation. Pas de bouillie pour un
	 * produit prêt à l'emploi.
	 */
	public static function checkPhyto(array $values): array {

		$amm = trim($values['amm'] ?? '');
		$ePhyto = ($amm === '') ? new \reference\Phyto() : \reference\PhytoLib::getByAmm($amm);

		if($amm !== '' and $ePhyto->empty()) {
			\Fail::log('work\Tool::routineValue.phytoAmm');
			return [];
		}

		$dose = $values['dose'] ?? NULL;

		if(\Filter::check(['float32', 'min' => 0.001, 'max' => NULL], $dose) === FALSE) {
			\Fail::log('work\Tool::routineValue.phytoDose');
			return [];
		}

		$unit = $values['unit'] ?? NULL;

		if(in_array($unit, self::PHYTO_UNITS, TRUE) === FALSE) {
			\Fail::log('work\Tool::routineValue.phytoDose');
			return [];
		}

		$readyToUse = $ePhyto->notEmpty() ? $ePhyto->isReadyToUse() : FALSE;
		$water = $values['water'] ?? '';

		if($readyToUse or $water === '') {
			$water = NULL;
		} else if(\Filter::check(['int', 'min' => 1, 'max' => NULL], $water)) {
			$water = (int)$water;
		} else {
			\Fail::log('work\Tool::routineValue.phytoWater');
			return [];
		}

		return [
			'amm' => $ePhyto->empty() ? NULL : $ePhyto['amm'],
			'dose' => (float)$dose,
			'unit' => $unit,
			'water' => $water,
			'functions' => $ePhyto->empty() ? NULL : $ePhyto['functions'],
			'formulation' => $ePhyto->empty() ? NULL : $ePhyto['formulation'],
			'organic' => $ePhyto->empty() ? FALSE : $ePhyto['organic'],
			'readyToUse' => $readyToUse,
		];

	}

	/**
	 * La dose, la bouillie et la surface traitée d'une intervention de traitement. NULL quand rien n'est
	 * saisi : à la création, l'intervention prend alors la dose et la bouillie de son produit
	 * (TaskLib::prepareTreatment()).
	 *
	 * La surface traitée est une part de la série (`part`, en %, 100 quand elle manque) ou, sans série,
	 * une surface en m² (`area`), puisqu'un % n'y rapporterait rien. Un même traitement part sur toutes
	 * les interventions d'un panneau qui mêle séries et espèces hors série : chacune ne garde que la clé
	 * qui la concerne. Une clé que le formulaire ne poste pas garde la valeur de `$current`, pour qu'un
	 * écran qui ne montre pas la surface ne la remette pas à 100 %.
	 */
	public static function checkTreatment(array $values, ?array $current, bool $withSeries): ?array {

		$dose = $values['dose'] ?? '';
		$unit = $values['unit'] ?? $current['unit'] ?? '';
		$water = $values['water'] ?? '';
		$part = $values['part'] ?? $current['part'] ?? '';
		$area = $values['area'] ?? $current['area'] ?? '';

		if($dose === '') {
			$dose = NULL;
		} else if(\Filter::check(['float32', 'min' => 0.001, 'max' => NULL], $dose)) {
			$dose = (float)$dose;
		} else {
			\Fail::log('series\Task::treatment.dose');
			return NULL;
		}

		// L'unité ne vaut qu'avec la dose qu'elle mesure.
		if($dose === NULL) {
			$unit = NULL;
		} else if(in_array($unit, self::PHYTO_UNITS, TRUE) === FALSE) {
			\Fail::log('series\Task::treatment.unit');
			return NULL;
		}

		if($water === '') {
			$water = NULL;
		} else if(\Filter::check(['int', 'min' => 1, 'max' => NULL], $water)) {
			$water = (int)$water;
		} else {
			\Fail::log('series\Task::treatment.water');
			return NULL;
		}

		// 100 % est la série entière, ce que dit déjà une part absente.
		if($withSeries === FALSE or $part === '') {
			$part = NULL;
		} else if(\Filter::check(['float32', 'min' => 1, 'max' => 100], $part)) {
			// Le champ avance au dixième, et une part plus fine ne se mesure pas au champ.
			$part = round((float)$part, 1);
			$part = ($part === 100.0) ? NULL : $part;
		} else {
			\Fail::log('series\Task::treatment.part');
			return NULL;
		}

		if($withSeries or $area === '') {
			$area = NULL;
		} else if(\Filter::check(['float32', 'min' => 0.1, 'max' => NULL], $area)) {
			$area = (float)$area;
		} else {
			\Fail::log('series\Task::treatment.area');
			return NULL;
		}

		if($dose === NULL and $water === NULL and $part === NULL and $area === NULL) {
			return NULL;
		}

		return [
			'dose' => $dose,
			'unit' => $unit,
			'water' => $water,
			'part' => $part,
			'area' => $area,
		];

	}

	/**
	 * Des cuves pleines, puis une dernière qui prend le reste. Un reste sous 50 mL ne fait pas une
	 * cuve de plus : c'est l'arrondi de la surface, pas une bouillie à préparer.
	 */
	public static function getTanks(float $water, float $capacity): array {

		$tanks = [];

		for($left = $water; $left > 0.05; $left -= $capacity) {
			$tanks[] = min($capacity, $left);
		}

		return $tanks;

	}

	public static function checkSprayer(array $values): array {

		$value = $values['capacity'] ?? NULL;

		if(\Filter::check(['float32', 'min' => 0.1, 'max' => NULL], $value)) {
			return [
				'capacity' => (float)$value,
			];
		} else {
			\Fail::log('work\Tool::routineValue.sprayer');
			return [];
		}

	}

	/**
	 * Le nombre de mottes, et la taille du plateau en cm, qui donne la place qu'il prend dans la pépinière
	 * (`Tool::getTrayArea()`) : longueur et largeur vont ensemble, et un plateau qui n'en donne aucune prend la taille
	 * par défaut. `routineValue` étant remplacé entier, un plateau modifié sans sa taille reprend donc celle-ci.
	 */
	public static function checkTray(array $values): array {

		$mask = ['int', 'min' => 1, 'max' => NULL, 'null' => TRUE];
		$maskSize = ['int', 'min' => 1, 'max' => Tool::TRAY_SIZE_MAX, 'null' => TRUE];
		$value = $values['value'] ?? NULL;

		if(($value and \Filter::check($mask, $value)) === FALSE) {
			\Fail::log('work\Tool::routineValue.tray');
			return [];
		}

		$size = [];

		foreach(['length', 'width'] as $key) {

			$size[$key] = $values[$key] ?? NULL;

			if($size[$key] === '') {
				$size[$key] = NULL;
			}

		}

		if($size['length'] === NULL and $size['width'] === NULL) {
			$size = ['length' => Tool::TRAY_LENGTH_DEFAULT, 'width' => Tool::TRAY_WIDTH_DEFAULT];
		}

		if(
			$size['length'] === NULL or
			$size['width'] === NULL or
			\Filter::check($maskSize, $size['length']) === FALSE or
			\Filter::check($maskSize, $size['width']) === FALSE
		) {
			\Fail::log('work\Tool::routineValue.traySize');
			return [];
		}

		return [
			'value' => (int)$value,
			'length' => (int)$size['length'],
			'width' => (int)$size['width'],
		];

	}

}
?>
