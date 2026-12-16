<?php
namespace quotation;

/**
 * Le référentiel des relevés de prix que les tests lisent : les six filières de Ouvretaferme et les cotations de base
 * (`community` à NULL). La base de dev, copie de la production, les porte. La copie publique ne les porte pas : la
 * démonstration copie la structure 7 sans le package `quotation` (`structure\DemoLib::COPY_PACKAGE_EXCLUDE`), et
 * `structure/fixture` ne pose que le décor. Ce qui manque se sème dans la transaction du test, par les Lib du produit,
 * et part avec elle.
 *
 * Deux lectures, selon ce que le cas exige :
 * - `getSectorBase()` et `getQuotationBase()` retrouvent une pièce du référentiel par ce qui la nomme (la filière
 *   par son rayon, la cotation par son nom et sa filière) et ne la posent qu'absente : la base de dev garde ses lignes,
 *   avec leurs graphies ;
 * - `createQuotationBase()` pose toujours une cotation de base neuve, pour un cas qui en exige la forme (une saison
 *   partielle, une filière précise) plutôt qu'une pièce qui existe déjà.
 *
 * Une filière ou une cotation posée ici ne se désigne jamais par son identifiant : une transaction annulée ne rend pas
 * l'auto-incrément, et la même filière change d'identifiant d'une méthode à l'autre.
 *
 * Un trait, pour des tests qui n'ont pas le même parent (`\Test`, `\dev\TransactionTest`, `catalog\CatalogFixtureTest`).
 * Il vit hors d'un `.t.php` pour la raison que donne `structure\StructureConnectionFixture`, et chaque fichier qui en
 * fait `use` le charge d'abord par `require_once`.
 */
trait QuotationBaseFixture {

	/**
	 * Le rang de la dernière cotation que `getQuotationsBaseActive()` a posée dans le test : son nom en tient, pour que
	 * les cotations posées se distinguent dans un message d'échec. Rien ne l'impose en base, la clé unique de
	 * `quotation` laissant passer deux lignes dont `community` est nul.
	 */
	protected int $quotationsBaseCreated = 0;

	/**
	 * Les six filières de Ouvretaferme sous les noms, les productions et l'ordre de la production : [nom, production].
	 * L'ordre de la liste est leur `position`.
	 */
	protected static function getSectorsBase(): array {

		return [
			Sector::VEGETABLE => ['Légumes', 'maraichage'],
			Sector::AROMATIC => ['Aromatiques', 'ppam'],
			Sector::FRUIT => ['Fruits', 'arboriculture'],
			Sector::SMALL_FRUIT => ['Petits fruits', 'petit-fruit'],
			Sector::NURSERY => ['Plants', 'maraichage'],
			Sector::MUSHROOM => ['Champignons', 'champignon'],
		];

	}

	/**
	 * Les cotations de base que des tests lisent par leur nom, telles que la production les porte : filière, espèce du
	 * référentiel, unité, saison, et les graphies dont la reconnaissance se sert (`QuotationLib::getIndex()`).
	 */
	protected static function getQuotationsBase(): array {

		return [
			'Courgette verte' => [
				'sector' => Sector::VEGETABLE,
				'plant' => 'courgette',
				'unit' => 'kg',
				'seasonMonths' => [5, 6, 7, 8, 9, 10],
				'aliases' => ['courgette', 'courgette verte', 'courgettes', 'courgettes vertes', 'courgette longue', 'petite courgette'],
			],
			'Basilic' => [
				'sector' => Sector::AROMATIC,
				'plant' => 'basilic',
				'unit' => 'bunch',
				'seasonMonths' => [5, 6, 7, 8, 9, 10],
				'aliases' => ['basilic', 'basilic genovese', 'basilic vert', 'botte basilic', 'botte de basilic'],
			],
			'Plant de basilic' => [
				'sector' => Sector::NURSERY,
				'plant' => 'basilic',
				'unit' => 'one',
				'seasonMonths' => [4, 5, 6, 7],
				'aliases' => ['plant basilic', 'plant de basilic', 'plants basilic', 'plants de basilic', 'basilic en pot'],
			],
		];

	}

	/** Les six filières de Ouvretaferme, posées celles qui manquent. */
	protected function seedSectorsBase(): void {

		foreach(array_keys(self::getSectorsBase()) as $sector) {
			$this->getSectorBase($sector);
		}

	}

	/** La filière de Ouvretaferme de ce rayon, posée si la base ne la porte pas. */
	protected function getSectorBase(string $sector): Sector {

		$eSector = Sector::model()
			->select(Sector::getSelection())
			->whereCommunity(NULL)
			->whereSector($sector)
			->get();

		if($eSector->notEmpty()) {
			return $eSector;
		}

		[$name, $production] = self::getSectorsBase()[$sector];

		$eSector = new Sector([
			'community' => new \structure\Structure(),
			'sector' => $sector,
			'name' => $name,
			'production' => $production,
			'position' => array_search($sector, array_keys(self::getSectorsBase()), TRUE),
		]);

		// Sans build() : `SectorLib::getPropertiesCreate()` ne prend que le nom d'une filière de groupe, et seul ce
		// semis pose une filière de Ouvretaferme
		SectorLib::create($eSector);

		return $eSector;

	}

	/** La cotation de base de ce nom (`getQuotationsBase()`), posée si la base ne la porte pas, avec son unité. */
	protected function getQuotationBase(string $name): Quotation {

		$quotation = self::getQuotationsBase()[$name];

		$eSector = $this->getSectorBase($quotation['sector']);

		$select = Quotation::getSelection();
		$select['unit'] = ['id', 'fqn', 'singular'];

		$eQuotation = Quotation::model()
			->select($select)
			->whereCommunity(NULL)
			->whereSector($eSector)
			->whereName($name)
			->whereStatus(Quotation::ACTIVE)
			->get();

		if($eQuotation->notEmpty()) {
			return $eQuotation;
		}

		$ePlant = \reference\Plant::model()
			->select(['id'])
			->whereFqn($quotation['plant'])
			->get();

		$eQuotation = $this->createQuotationBase($name, $quotation['seasonMonths'], $quotation['sector'], $quotation['unit'], $ePlant, $quotation['aliases']);

		return Quotation::model()
			->select($select)
			->whereId($eQuotation)
			->get();

	}

	/**
	 * Les `$count` premières cotations de base actives par identifiant, de la filière `$sector` quand elle est donnée,
	 * que `$filter` retient quand il l'est. Celles qui manquent se posent, de la saison `$seasonMonths`, toute l'année
	 * par défaut pour un cas qui se joue quel que soit le mois. La base de dev en porte assez : un test qui prenait la
	 * première cotation venue y lit toujours la même. Rend une collection indexée par identifiant, chaque cotation avec
	 * son nom, sa filière et sa saison.
	 */
	protected function getQuotationsBaseActive(int $count, ?\Closure $filter = NULL, ?array $seasonMonths = NULL, ?string $sector = NULL): \Collection {

		$select = ['id', 'name', 'sector', 'seasonMonths'];

		$mQuotation = Quotation::model()
			->select($select)
			->whereCommunity(NULL)
			->whereStatus(Quotation::ACTIVE)
			->sort(['id' => SORT_ASC]);

		if($sector !== NULL) {
			$mQuotation->whereSector($this->getSectorBase($sector));
		}

		$cQuotation = new \Collection();

		foreach($mQuotation->getCollection() as $eQuotation) {

			if($cQuotation->count() === $count) {
				break;
			}

			if($filter === NULL or $filter($eQuotation)) {
				$cQuotation[$eQuotation['id']] = $eQuotation;
			}

		}

		while($cQuotation->count() < $count) {

			$eQuotation = $this->createQuotationBase('zzTest cotation de base '.(++$this->quotationsBaseCreated), $seasonMonths ?? range(1, 12), $sector ?? Sector::VEGETABLE);

			$eQuotation = Quotation::model()
				->select($select)
				->whereId($eQuotation)
				->get();

			// Une cotation posée que le filtre écarterait trahirait des mois de saison mal choisis par l'appelant.
			$this->assertTrue($filter === NULL or $filter($eQuotation));

			$cQuotation[$eQuotation['id']] = $eQuotation;

		}

		return $cQuotation;

	}

	/** La première cotation de base active par identifiant que `$filter` retient, posée si la base n'en porte aucune. */
	protected function getQuotationBaseActive(?\Closure $filter = NULL, ?array $seasonMonths = NULL): Quotation {
		return $this->getQuotationsBaseActive(1, $filter, $seasonMonths)->first();
	}

	/** Une cotation de base active en saison ce mois-là, posée si la base n'en porte aucune. */
	protected function getQuotationBaseInSeason(int $month): Quotation {
		return $this->getQuotationBaseActive(fn(Quotation $eQuotation) => in_array($month, (array)$eQuotation['seasonMonths'], TRUE));
	}

	/**
	 * Une cotation de base neuve, de cette saison et de cette filière. L'index des graphies de la reconnaissance est
	 * mémoïsé par processus : il est vidé pour qu'elle y entre.
	 */
	protected function createQuotationBase(string $name, array $seasonMonths, string $sector = Sector::VEGETABLE, string $unit = 'kg', \reference\Plant $ePlant = new \reference\Plant(), array $aliases = []): Quotation {

		$eUnit = \product\Unit::model()
			->select(['id', 'fqn'])
			->whereStructure(NULL)
			->whereFqn($unit)
			->get();

		$eQuotation = new Quotation([
			'community' => new \structure\Structure(),
			'sector' => $this->getSectorBase($sector),
			'plant' => $ePlant,
			'name' => $name,
			'unit' => $eUnit,
			'aliases' => $aliases,
			'seasonMonths' => $seasonMonths,
		]);

		// Sans build() : il jugerait le nom, l'espèce et l'unité saisis, que le test fixe à des valeurs valides
		QuotationLib::create($eQuotation);

		QuotationLib::resetIndex();

		return $eQuotation;

	}

}
?>
