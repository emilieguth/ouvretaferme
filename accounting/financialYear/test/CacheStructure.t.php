<?php
namespace financialYear;

/**
 * Les mémoïsations de la comptabilité sont-elles indexées par structure ?
 *
 * La compta est multi-tenant : une base physique par structure, et des identifiants qui repartent
 * de 1 dans chacune. Un cache dont la clé ne porte pas la structure rend donc la donnée de la
 * précédente dès qu'un même processus en visite deux, ce que font `StructureLib::runAccountingAll()`
 * et tout script de balayage du parc.
 *
 * Deux caches sont couverts, ceux posés pour supprimer les N+1 de l'écran de clôture (468 requêtes
 * SQL sur une structure du parc, ramenées à 100) :
 *
 *  - `FinancialYearLib::getLastFinancialYear()`, clé `last-<structure>` ;
 *  - `DepreciationLib::getByFinancialYearForAsset()`, clé `<structure>-<exercice>`.
 *
 * ⚠️ Ce test existe parce que rien d'autre ne les couvre. Mesuré le 21 août 2026 : en remplaçant la
 * clé des dépréciations par le seul identifiant d'exercice, `DepreciationBooking` passait encore
 * à 37 assertions sans échec : cette suite ne travaille que sur une structure, et aucune autre ne
 * change de base en cours de processus. Le garde était juste par la règle, pas par vérification.
 *
 * Il ne peut pas non plus être mis en défaut par les données actuelles : `assetDepreciation` est
 * vide dans les 425 bases de dev (contrôle du contrôle : 743 lignes dans `asset`). D'où la fixture
 * ci-dessous, qui crée la seule ligne qui rende la collision observable.
 *
 * Tout ce que les deux cas comparent est posé par le fichier : l'exercice du premier, et pour le
 * second l'immobilisation, l'exercice et la dépréciation, écrits dans les deux bases sur le MÊME
 * identifiant, qui est justement la collision surveillée. La seule chose qui reste lue est le décor
 * qu'aucun test ne peut monter : deux bases de structure réelles, celles des fermes du décor
 * qui tiennent la comptabilité. Une structure neuve ne ferait pas
 * l'affaire, `StructureLib::create()` émettant un `CREATE DATABASE` qui validerait la transaction du
 * test. Chaque cas le déclare donc au premier geste, et échoue en le nommant.
 *
 * Lancement : dev/test package=financialYear file=CacheStructure
 */
class CacheStructureTest extends \Test {

	/**
	 * Deux structures qui partagent une immobilisation et un exercice de même identifiant.
	 *
	 * C'est cette collision d'identifiants qui rend le test discriminant : sans elle, une clé
	 * globale ne se ferait jamais prendre. Ce sont les deux fermes du décor qui tiennent la
	 * comptabilité (`structure\FixtureLib`), dont la base existe partout où le décor est semé.
	 */
	const CANDIDATES = [\structure\FixtureLib::F7, \structure\FixtureLib::F8];

	/**
	 * L'identifiant que l'immobilisation et l'exercice du second cas portent dans les DEUX bases.
	 *
	 * Il est imposé à l'insertion plutôt que laissé à la séquence : la collision est le sujet du test,
	 * elle ne peut pas dépendre de ce que la copie de dev a importé. Pris très au-delà de ce que les
	 * séquences atteignent, une valeur déjà prise se signalant de toute façon en doublon de clé.
	 */
	const SHARED_ID = 2000000001;

	private array $structures = [];

	/** L'immobilisation dont la lecture a rempli le cache des dépréciations, à purger avant le rollback. */
	private \asset\Asset $eAssetCached;

	public function init(): void {

		foreach(self::CANDIDATES as $structureId) {

			$eStructure = \structure\Structure::model()
				->select(\structure\Structure::getSelection())
				->whereId($structureId)
				->get();

			if($eStructure->empty()) {
				continue;
			}

			$this->structures[] = $eStructure;

			if(count($this->structures) === 2) {
				break;
			}

		}

		// Une base doit être connectée avant setUp() : sans elle les packages de la comptabilité ne
		// sont pas routés, et l'ouverture de transaction échoue sur « Package 'journal' is not
		// registered ».
		//
		// Les DEUX structures sont connectées ici, et pas seulement la première : la connexion migre
		// la base, et une migration ne joue jamais dans une transaction ouverte (MigrateLib::live()
		// rend la main, un DDL la validerait). La seconde, connectée depuis la méthode de test, y
		// resterait donc au schéma d'avant et la requête échouerait sur une colonne inconnue.
		foreach($this->structures as $eStructure) {
			$this->connect($eStructure);
		}

		if($this->structures !== []) {
			$this->connect($this->structures[0]);
		}

	}

	/**
	 * Toutes les bases de structure vivent sur la même connexion : une seule transaction couvre
	 * donc les deux, y compris après le changement de base, `ModuleModel::resetDatabases()` ne
	 * touchant qu'au routage des packages et non au PDO.
	 */
	public function setUp(): void {

		\journal\Operation::model()->beginTransaction();

		// \Test garde l'objet d'une méthode à l'autre : ce que la précédente a mémorisé ne vaut plus,
		// sa transaction étant annulée.
		$this->eAssetCached = new \asset\Asset();

		$this->deleteFinancialYearCache();

	}

	/**
	 * Le rollback défait la base, pas la mémoire : les caches que la méthode a remplis rendraient des
	 * lignes qui n'existent plus, aux fichiers suivants du paquet comme au test suivant de celui-ci.
	 * La purge des dépréciations passe par une écriture, elle vient donc avant le rollback qui l'annule.
	 */
	public function tearDown(): void {

		$this->deleteDepreciationCache();

		\journal\Operation::model()->rollBack();

		$this->deleteFinancialYearCache();

	}

	private function deleteFinancialYearCache(): void {

		foreach($this->structures as $eStructure) {
			FinancialYearLib::deleteCache($eStructure);
		}

	}

	/**
	 * `DepreciationLib` n'expose pas de purge, mais `deleteByAsset()` vide le sac en entier, sans
	 * regarder l'immobilisation qu'on lui donne : une seule suffit donc, et la base connectée au moment
	 * de l'appel est celle où elle a été posée.
	 */
	private function deleteDepreciationCache(): void {

		if($this->eAssetCached->empty()) {
			return;
		}

		$this->connect($this->structures[0]);

		\asset\DepreciationLib::deleteByAsset($this->eAssetCached);

	}

	private function connect(\structure\Structure $eStructure): void {
		\structure\StructureLib::connectDatabase($eStructure, migrate: TRUE);
	}

	/**
	 * Le dernier exercice rendu doit toujours être celui de la structure connectée.
	 *
	 * Chaque base reçoit son exercice, daté plus tard que tout ce qu'elle porte : le dernier exercice
	 * devient celui du test, et non ce qu'un import de production a laissé. Les deux se distinguent par
	 * leur date de fin et non par leur identifiant, deux bases pouvant très bien rendre le même numéro,
	 * ce qui est précisément la collision que ce fichier surveille.
	 *
	 * Les exercices sont posés avant la première lecture : les poser au fil de la boucle laisserait la
	 * seconde structure lire un cache que la première a déjà rempli, sans qu'on sache si c'est la clé
	 * ou l'ordre qui a rendu la bonne valeur.
	 */
	public function testLastFinancialYearFollowsStructure(): void {

		if($this->requireTwoStructures() === FALSE) {
			return;
		}

		$endDates = ['2099-12-31', '2098-12-31'];

		foreach($this->structures as $index => $eStructure) {

			$this->connect($eStructure);
			$this->insertFinancialYear($endDates[$index]);

			FinancialYearLib::deleteCache($eStructure);

		}

		foreach($this->structures as $index => $eStructure) {

			$this->connect($eStructure);

			$eFinancialYearCached = FinancialYearLib::getLastFinancialYear();

			$this->assertEquals(
				$endDates[$index],
				$eFinancialYearCached['endDate'] ?? NULL,
				'structure #'.$eStructure['id'].' : le dernier exercice mémoïsé est celui posé dans sa base, et non celui de la structure lue avant elle'
			);

		}

	}

	/**
	 * Un exercice dans la base connectée, au plus tard de son historique.
	 *
	 * Écrit par le modèle et non par `FinancialYearLib::create()`, qui monte le plan de comptes de
	 * l'exercice : ce cas ne lit que sa date de fin, et le plan d'une structure du décor n'a pas à bouger
	 * pour lui. `accountingType` n'est lu nulle part ici, mais la colonne n'accepte pas NULL.
	 */
	private function insertFinancialYear(string $endDate, ?int $id = NULL): FinancialYear {

		$eFinancialYear = new FinancialYear([
			'id' => $id,
			'startDate' => substr($endDate, 0, 4).'-01-01',
			'endDate' => $endDate,
			'status' => FinancialYear::OPEN,
			'taxSystem' => FinancialYear::MICRO_BA,
			'plan' => FinancialYear::AGRICULTURAL,
			'accountingType' => FinancialYear::CASH,
			'accountingMode' => FinancialYear::ACCOUNTING,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
		]);

		if($id === NULL) {
			unset($eFinancialYear['id']);
		}

		FinancialYear::model()->insert($eFinancialYear);

		return $eFinancialYear;

	}

	/** Les deux bases de structure que la collision d'identifiants exige, et qu'un test ne peut pas monter. */
	private function requireTwoStructures(): bool {

		return $this->assertTrue(count($this->structures) >= 2, 'les structures '.implode(', ', self::CANDIDATES).' du décor existent : sans deux bases réelles, aucune clé de cache ne peut être prise en défaut');

	}

	/**
	 * Une dépréciation enregistrée sur une structure ne doit pas paraître sur une autre, alors même
	 * que l'immobilisation et l'exercice y portent les mêmes identifiants.
	 *
	 * La collision est posée et non cherchée dans le parc : la même paire d'identifiants est écrite
	 * dans les deux bases. C'est ce qui manquait au fichier, qui lisait l'immobilisation #1 et
	 * l'exercice #1 de deux structures importées et se déclarait vert quand une seule ne les avait pas,
	 * sans avoir rien mesuré.
	 */
	public function testDepreciationDoesNotLeakBetweenStructures(): void {

		if($this->requireTwoStructures() === FALSE) {
			return;
		}

		[$eStructureA, $eStructureB] = $this->structures;

		if($this->requireUser($eStructureA) === FALSE or $this->requireUser($eStructureB) === FALSE) {
			return;
		}

		$this->connect($eStructureA);

		$eAssetA = $this->insertAsset($eStructureA);
		$eFinancialYearA = $this->insertFinancialYear('2097-12-31', self::SHARED_ID);

		// Posée par le modèle : le Lib purge justement le cache qu'on veut piéger, et son create()
		// remplace la dépréciation du couple, ce qui n'a pas de sens sur un couple qui vient de naître.
		$eDepreciation = new \asset\Depreciation([
			'asset' => $eAssetA,
			'financialYear' => $eFinancialYearA,
			'amount' => 1234.56,
			'way' => \asset\Depreciation::DOTATION,
			'type' => \asset\Depreciation::NORMAL,
			'date' => $eFinancialYearA['endDate'],
		]);

		\asset\Depreciation::model()->insert($eDepreciation);

		$this->eAssetCached = $eAssetA;

		$eDepreciationA = \asset\DepreciationLib::getByFinancialYearForAsset($eAssetA, $eFinancialYearA);

		// Contrôle du contrôle : sans cette lecture le cache ne serait pas rempli, et l'assertion
		// suivante passerait pour de mauvaises raisons.
		$this->assertEquals(1234.56, (float)($eDepreciationA['amount'] ?? 0), 'structure #'.$eStructureA['id'].' : la dépréciation posée est bien lue, donc le cache est rempli');

		$this->connect($eStructureB);

		$eAssetB = $this->insertAsset($eStructureB);
		$eFinancialYearB = $this->insertFinancialYear('2097-12-31', self::SHARED_ID);

		$this->assertEquals($eAssetA['id'], $eAssetB['id'], 'les deux immobilisations portent bien le même identifiant, sans quoi aucune clé de cache ne serait discriminée');

		$eDepreciationB = \asset\DepreciationLib::getByFinancialYearForAsset($eAssetB, $eFinancialYearB);

		$this->assertTrue($eDepreciationB->empty(), 'structure #'.$eStructureB['id'].' : aucune dépréciation, celle de la structure #'.$eStructureA['id'].' ne traverse pas le cache');

	}

	/**
	 * Une immobilisation dans la base connectée, sur l'identifiant partagé.
	 *
	 * Écrite par le modèle, le Lib ne laissant pas choisir l'identifiant et montant tout un plan
	 * d'amortissement dont ce cas n'a que faire : seule la clé du cache est en jeu ici.
	 */
	private function insertAsset(\structure\Structure $eStructure): \asset\Asset {

		$eAsset = new \asset\Asset([
			'id' => self::SHARED_ID,
			'accountNumber' => '2154',
			'accountLabel' => 'Matériel industriel',
			'description' => 'Immobilisation du test de cache',
			'value' => 10000.00,
			'economicMode' => \asset\Asset::LINEAR,
			'fiscalMode' => \asset\Asset::LINEAR,
			'createdBy' => $this->getUser($eStructure),
		]);

		\asset\Asset::model()->insert($eAsset);

		return $eAsset;

	}

	private function getUser(\structure\Structure $eStructure): \user\User {

		return \asset\AssetFixtureTest::getUserByStructure($eStructure);

	}

	/** L'auteur que la colonne `createdBy` exige, et que la ligne de commande n'a pas. */
	private function requireUser(\structure\Structure $eStructure): bool {

		return $this->assertTrue($this->getUser($eStructure)->notEmpty(), 'la structure '.$eStructure['id'].' a un membre, auteur de l\'immobilisation posée');

	}

}
?>
