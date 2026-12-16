<?php
namespace structure;

class FeatureLib extends FeatureCrud {

	use ConfLib;
	use \Notifiable;

	/**
	 * Ce qu'une fonctionnalité déclarée est pour un lecteur : lancée pour toutes les structures, en bêta
	 * pour au moins une des siennes, ou pas encore. Une bêta qu'aucune de ses structures n'a se lit
	 * « pas encore », qu'une structure puisse l'allumer ou non.
	 */
	const LAUNCHED = 'launched';
	const BETA = 'beta';
	const NOT_YET = 'notYet';

	/**
	 * Les fonctionnalités que les packages déclarent en répondant à `getFeatures`, de la forme
	 * `<package>-<nom> => ['launched' => bool, 'accepts' => fn(Structure $eStructure): bool]`.
	 * `accepts` dit si une structure est dans la bêta, et ne se demande pas une fois la fonctionnalité
	 * lancée. La closure ne lit que la ligne de la structure et sa `Feature`, jamais une base
	 * `structure_<id>`, que `connectDatabase()` migrerait à chaque appel.
	 *
	 * Rien n'est mémoïsé : la liste se recompose à chaque lecture, par quelques appels qui ne lisent
	 * aucune base.
	 */
	public static function getDeclarations(): array {

		$declarations = [];

		foreach(self::notify('getFeatures') as $declarationsByPackage) {

			foreach($declarationsByPackage as $key => $declaration) {

				if(array_key_exists($key, $declarations)) {
					throw new \Exception('Feature '.$key.' is declared twice');
				}

				$declarations[$key] = $declaration;

			}

		}

		return $declarations;

	}

	/**
	 * La liste fermée des clés qu'une leçon peut porter.
	 */
	public static function getKeys(): array {
		return array_keys(self::getDeclarations());
	}

	/**
	 * Une clé que plus aucun package ne déclare est lancée : une fonctionnalité qui sort de bêta perd
	 * ses constantes, et ce qui la cite ne doit pas passer « pas encore » chez tout le monde.
	 *
	 * @param \Collection $cStructure Les structures du lecteur, à plat
	 */
	public static function getStatus(string $key, \Collection $cStructure): string {

		$declarations = self::getDeclarations();

		if(array_key_exists($key, $declarations) === FALSE) {
			return self::LAUNCHED;
		}

		return self::getStatusByDeclaration($declarations[$key], $cStructure);

	}

	public static function getStatusByDeclaration(array $declaration, \Collection $cStructure): string {

		if($declaration['launched']) {
			return self::LAUNCHED;
		}

		return $cStructure->contains($declaration['accepts']) ? self::BETA : self::NOT_YET;

	}

	/**
	 * Range dans le mémo la ligne que la lecture des structures a déjà chargée sous `feature`
	 * (`StructureLib::getByUser()`, `withFeature`) : la relire enverrait la même requête une seconde fois.
	 * Une structure sans ligne n'est pas rangée, `getByStructure()` lui rendra ses défauts.
	 *
	 * Les structures arrivent par type puis par id, comme `StructureLib::getOnline()` les rend, et se parcourent
	 * sans `linearize()` : une collection vide n'a qu'un niveau, et `linearize()` lève sur un seul niveau.
	 */
	public static function memorizeFromStructures(\Collection $ccStructure): void {

		foreach($ccStructure as $cStructure) {

			foreach($cStructure as $eStructure) {

				$eFeature = $eStructure['feature'];

				if($eFeature->notEmpty()) {
					$eFeature['structure'] = $eStructure;
					self::$cachedByStructure[$eStructure['id']] = $eFeature;
				}

			}

		}

	}

	/**
	 * ⚠️ Les défauts se lisent **ici et nulle part ailleurs**. Un groupe de formation ouvre avec ses
	 * promotions et ses fermes école allumées ; relire la déclaration plus tard écraserait ce que
	 * l'administrateur a décidé depuis. Passé cette ligne, c'est la colonne qui fait foi.
	 */
	public static function createForStructure(\structure\Structure $eStructure): void {

		$eStructure->expects(['legalCountry']);

		$e = new Feature([
			'structure' => $eStructure,
			'hasStart' => $eStructure->acceptCommunityStart(),
		]);

		foreach(CommunityFeatureLib::getDefaults($eStructure) as $feature) {
			$e[$feature] = TRUE;
		}

		self::create($e);

	}

	/**
	 * La condition porte sur la colonne et non sur une relecture : deux premiers gestes simultanés
	 * n'inscrivent l'outil qu'une fois.
	 */
	public static function addToolbox(Structure $eStructure, string $tool): void {

		$field = Feature::model()->field('hasToolbox');
		$value = Feature::model()->format($tool);

		Feature::model()
			->whereStructure($eStructure)
			->where('JSON_CONTAINS('.$field.', JSON_QUOTE('.$value.')) = 0')
			->update([
				'hasToolbox' => new \Sql('JSON_ARRAY_APPEND('.$field.', \'$\', '.$value.')')
			]);

		self::forget($eStructure);

	}

	/**
	 * Les structures actives qui ont inscrit l'outil, que les crons d'un outil parcourent : la colonne
	 * se lit dans la base commune, l'outil dans la base de chaque structure. Une structure fermée ne
	 * reçoit plus de rappel et ne recalcule plus ses échéances, personne n'y travaillant plus.
	 */
	public static function getStructuresByToolbox(string $tool): \Collection {

		$field = Feature::model()->field('m1.hasToolbox');
		$value = Feature::model()->format($tool);

		return Feature::model()
			->join(Structure::model(), 'm2.id = m1.structure')
			->where('m2.status', Structure::ACTIVE)
			->where('JSON_CONTAINS('.$field.', JSON_QUOTE('.$value.')) = 1')
			->getColumn('structure');

	}

	public static function removeToolbox(Structure $eStructure, string $tool): void {

		$field = Feature::model()->field('hasToolbox');
		$value = Feature::model()->format($tool);

		Feature::model()
			->whereStructure($eStructure)
			->where('JSON_CONTAINS('.$field.', JSON_QUOTE('.$value.')) = 1')
			->update([
				'hasToolbox' => new \Sql('JSON_REMOVE('.$field.', JSON_UNQUOTE(JSON_SEARCH('.$field.', \'one\', '.$value.')))')
			]);

		self::forget($eStructure);

	}

	public static function update(\Element $e, array $properties): void {

		parent::update($e, $properties);

		self::forget(self::getStructure($e));

	}

	public static function updateFeature(Structure $eStructure, string $feature, bool $value): void {

		\structure\Feature::model()
			->whereStructure($eStructure)
			->update([$feature => $value]);

		self::forget($eStructure);

	}

}
