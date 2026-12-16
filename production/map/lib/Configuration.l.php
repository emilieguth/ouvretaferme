<?php
namespace map;

/**
 * Le réglage de production d'une structure, une ligne par structure : saisons, rotations, planches par
 * défaut, retard du planning, et le terrain de l'onglet 3D.
 */
class ConfigurationLib extends ConfigurationCrud {

	use \structure\ConfLib;

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['decorGrass', 'decorSoil', 'decorMeadow'];
	}

	public static function getPropertiesCrop(): array {
		return ['defaultBedLength', 'defaultBedWidth', 'defaultAlleyWidth', 'rotationYears', 'rotationExclude'];
	}

	/**
	 * La ligne d'une structure neuve : l'année en cours, et la suivante dès le mois qui précède le
	 * changement de saison.
	 */
	public static function createForStructure(\structure\Structure $eStructure): void {

		$eConfiguration = new Configuration([
			'structure' => $eStructure,
		] + self::getSeasonsNew());

		Configuration::model()->insert($eConfiguration);

		self::forget($eStructure);

	}

	private static function getSeasonsNew(): array {

		return [
			'seasonFirst' => \Clock::year(),
			'seasonLast' => \Clock::format('n') >= (\structure\StructureSetting::NEW_SEASON - 1) ? \Clock::year() + 1 : \Clock::year()
		];

	}

	/**
	 * Écrit des valeurs connues d'avance dans la ligne d'une structure, sans `build()` : réservé aux
	 * scripts qui posent un réglage recopié ou calculé (ferme école, test).
	 */
	public static function updateProperties(\structure\Structure $eStructure, array $values): void {

		// La ligne se désigne par sa structure, unique : l'appelant n'a pas l'identifiant de la ligne.
		Configuration::model()
			->whereStructure($eStructure)
			->update($values);

		self::forget($eStructure);

	}

	/**
	 * La configuration d'une structure dont le jeton ouvre la page publique de la scène, avec la structure que lit `acceptScenePublic()`. Un
	 * jeton qui n'a pas la forme de ceux que `Configuration::getNewSceneToken()` tire ne va pas jusqu'à la base.
	 */
	public static function getBySceneToken(\structure\Structure $eStructure, string $token): Configuration {

		if(strlen($token) !== 30 or ctype_xdigit($token) === FALSE) {
			return new Configuration();
		}

		return Configuration::model()
			->select(Configuration::getSelection())
			->whereStructure($eStructure)
			->whereSceneToken($token)
			->get();

	}

	/**
	 * L'état que `acceptOpenScene()` et `acceptCloseScene()` ont jugé se relit sous verrou : de deux ouvertures croisées, la seconde
	 * ne remplace pas le jeton que la première a peut-être déjà donné, elle reprend celui qui est en base.
	 */
	public static function openScene(Configuration $e): void {

		Configuration::model()->beginTransaction();

			$e['sceneToken'] = self::getSceneTokenForUpdate($e);

			if($e['sceneToken'] === NULL) {
				$e['sceneToken'] = Configuration::getNewSceneToken();
				self::update($e, ['sceneToken']);
			}

		Configuration::model()->commit();

	}

	/**
	 * Le bouton Ignorer du plan de culture : la saison ne reprend aucune série annuelle de la précédente. La liste se relit
	 * sous verrou, pour que deux saisons ignorées en même temps s'ajoutent l'une à l'autre.
	 */
	public static function ignoreImportAnnual(Configuration $e, int $season): void {

		Configuration::model()->beginTransaction();

			$e['seriesImportIgnored'] = Configuration::model()
				->select('seriesImportIgnored')
				->whereId($e)
				->option('for-update')
				->getValue('seriesImportIgnored');

			if(in_array($season, $e['seriesImportIgnored'], TRUE) === FALSE) {

				$e['seriesImportIgnored'][] = $season;
				sort($e['seriesImportIgnored']);

				self::update($e, ['seriesImportIgnored']);

			}

		Configuration::model()->commit();

	}

	public static function closeScene(Configuration $e): void {

		Configuration::model()->beginTransaction();

			$sceneToken = self::getSceneTokenForUpdate($e);

			// Entre la validation et le verrou, un autre onglet peut avoir fermé la page : la carte rendue est alors fermée, sans seconde écriture
			$e['sceneToken'] = NULL;

			if($sceneToken !== NULL) {
				self::update($e, ['sceneToken']);
			}

		Configuration::model()->commit();

	}

	private static function getSceneTokenForUpdate(Configuration $e): ?string {

		return Configuration::model()
			->whereId($e)
			->option('for-update')
			->getValue('sceneToken');

	}

	public static function updateSeasonFirst(Configuration $e, int $increment): void {

		if($increment !== -1 and $increment !== 1) {
			Configuration::fail('seasonFirst.check');
			return;
		}

		Configuration::model()
			->where('seasonFirst + '.$increment.' <= seasonLast')
			->update($e, [
				'seasonFirst' => new \Sql('seasonFirst + '.$increment)
			]);

		self::forget($e['structure']);

	}

	public static function updateSeasonLast(Configuration $e, int $increment): void {

		if($increment !== -1 and $increment !== 1) {
			Configuration::fail('seasonLast.check');
			return;
		}

		// La borne se juge dans la requête, pour que deux gestes simultanés ne la franchissent pas : aucune ligne écrite en
		// ajoutant une saison, c'est le plafond des dix ans
		$affected = Configuration::model()
			->where('seasonLast + '.$increment.' BETWEEN seasonFirst AND '.Configuration::getSeasonMax())
			->update($e, [
				'seasonLast' => new \Sql('seasonLast + '.$increment)
			]);

		if(
			$affected === 0 and
			$increment === 1
		) {
			Configuration::fail('seasonLast.future');
			return;
		}

		self::forget($e['structure']);

	}

	/**
	 * Ouvre les saisons jusqu'à `$season`, celle d'une série que l'on crée au-delà de la dernière. Les saisons d'une
	 * structure se suivent sans trou : celles d'entre les deux s'ouvrent avec elle. Le plafond, qui ne dépend que de
	 * l'horloge, se juge avant la requête ; la requête ne fait que monter, pour que deux créations simultanées laissent
	 * la plus lointaine des deux.
	 */
	public static function updateSeasonLastTo(Configuration $e, int $season): void {

		if($season > Configuration::getSeasonMax()) {
			Configuration::fail('seasonLast.future');
			return;
		}

		Configuration::model()
			->where('seasonLast < '.$season)
			->update($e, [
				'seasonLast' => $season
			]);

		self::forget($e['structure']);

	}

	/**
	 * Le changement d'année, dans la base de la structure connectée, que le cron ouvre l'une après
	 * l'autre : l'écriture se désigne par la saison et non par un élément chargé, et garde donc un
	 * tableau de valeurs.
	 */
	public static function createNextSeason(): void {

		$newSeason = \Clock::year() + 1;

		Configuration::model()
			->where('seasonLast < '.$newSeason)
			->update([
				'seasonLast' => $newSeason
			]);

		self::forgetAll();

	}

	/**
	 * Retire la ligne de la structure, pour une duplication qui la remplace par celle de sa source.
	 */
	public static function deleteByStructure(\structure\Structure $eStructure): void {

		$eConfiguration = Configuration::model()
			->select(['id', 'structure'])
			->whereStructure($eStructure)
			->get();

		if($eConfiguration->notEmpty()) {
			self::delete($eConfiguration);
		}

	}

	/**
	 * Une structure insérée hors de `StructureLib::create()` n'a pas sa ligne : elle s'insère alors avec
	 * les saisons d'une structure neuve, et l'unicité par structure écarte l'insertion dans tous les
	 * autres cas.
	 */
	private static function ensure(\structure\Structure $eStructure): void {

		$eConfiguration = new Configuration(['structure' => $eStructure] + self::getSeasonsNew());

		Configuration::model()
			->option('add-ignore')
			->insert($eConfiguration);

		self::forget($eStructure);

	}

	/**
	 * Le terrain posé depuis la 3D. Une structure n'a qu'un réglage : le poser une seconde fois le
	 * remplace.
	 */
	public static function create(Configuration $e): void {

		$e->expects(['structure', 'decorGrass', 'decorSoil', 'decorMeadow']);

		Configuration::model()->beginTransaction();

			self::ensure($e['structure']);

			// La ligne de la structure n'est pas `$e`, qui n'a pas d'id : l'écriture se désigne par la
			// structure, et garde donc un tableau de valeurs.
			Configuration::model()
				->whereStructure($e['structure'])
				->update($e->extracts(['decorGrass', 'decorSoil', 'decorMeadow']));

			self::forget($e['structure']);

		Configuration::model()->commit();

	}

	/**
	 * La structure a désormais son propre décor : un plan qu'elle vide reste vide, le décor par défaut ne revient plus.
	 */
	public static function adoptDecor(\structure\Structure $eStructure): void {

		Configuration::model()->beginTransaction();

			self::ensure($eStructure);
			self::markDecor($eStructure, TRUE);

		Configuration::model()->commit();

	}

	/**
	 * L'adoption défaite par Annuler : le plan retrouve le décor par défaut. Le réglage du terrain reste tel qu'il est.
	 */
	public static function unadoptDecor(\structure\Structure $eStructure): void {
		self::markDecor($eStructure, FALSE);
	}

	private static function markDecor(\structure\Structure $eStructure, bool $adopted): void {

		// La ligne se désigne par la structure, qui n'en a qu'une, et non par un élément chargé : l'écriture garde donc un
		// tableau de valeurs.
		Configuration::model()
			->whereStructure($eStructure)
			->whereDecorAdopted($adopted === FALSE)
			->update(['decorAdopted' => $adopted]);

		self::forget($eStructure);

	}

}
?>
