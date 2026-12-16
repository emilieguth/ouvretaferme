<?php
namespace product;

class UnitLib extends UnitCrud {

	/**
	 * Les unités convertibles entre elles, et **le nombre entier** de la plus petite unité de leur
	 * famille physique qu'elles valent — le gramme pour les poids, le millilitre pour les volumes.
	 *
	 * Des entiers, et la plus petite unité pour référence, pour une raison mesurée : écrite en
	 * fractions du kilo, la table donnait `gram → ton = round(0.000001, 4)` = **0.0**. Un appelant
	 * qui divise par ce facteur rendait alors 500 sur toute une boutique publique, et un demi-million
	 * de grammes se détruisait sous un message de succès. Aucun arrondi ici : le rapport de deux
	 * entiers dit exactement ce qu'il vaut, sur toute l'amplitude de la table — du millionième au
	 * million.
	 *
	 * **Distincte de `quotation\SuggestionLib::UNITS`, et il faut qu'elle le reste, y compris le
	 * jour du rapatriement.** Celle-là sert les relevés de prix et ignore le gramme, le litre et la
	 * tonne, qu'une quantité doit connaitre. Celle-ci est aussi le seul modèle de familles physiques
	 * du dépôt, et le seul à porter les volumes : conservée par décision du
	 * 2026-09-08 malgré le retrait de son appelant, pour le rapatriement de cette seconde table
	 * sur `product\Unit` (backlog n° 13).
	 *
	 * **Tout ce qui compte des objets en est absent volontairement** — pièce, unité, botte,
	 * barquette, sachet, bouteille, colis, boîte, forfait, heure. Une botte n'a pas de poids,
	 * et deux unités qui comptent ne se convertissent qu'avec elles-mêmes : aucun facteur n'est
	 * jamais inventé.
	 */
	const CONVERSIONS = [
		'ton' => ['weight', 1000000],
		'kg' => ['weight', 1000],
		'gram-500' => ['weight', 500],
		'gram-250' => ['weight', 250],
		'gram-100' => ['weight', 100],
		'gram' => ['weight', 1],
		'liter' => ['volume', 1000],
		'centiliter' => ['volume', 10],
		'milliliter' => ['volume', 1],
	];

	/**
	 * Combien d'unités de $eUnitTo vaut une unité de $eUnitFrom. NULL quand la conversion
	 * n'existe pas : deux unités qui comptent des objets différents, ou deux familles physiques
	 * distinctes.
	 *
	 * La même unité rend 1.0 sans passer par la table : une botte vaut une botte, et une unité
	 * que la structure s'est créée elle-même se convertit avec elle-même. Seule l'identité
	 * l'autorise, jamais une équivalence supposée.
	 */
	public static function getConversion(Unit $eUnitFrom, Unit $eUnitTo): ?float {

		$eUnitFrom->expects(['fqn']);
		$eUnitTo->expects(['fqn']);

		// Une unité s'identifie par son `fqn`. Celle qu'une structure s'est créée elle-même n'en a
		// pas et ne s'identifie alors que par sa ligne — d'où la lecture de l'id sur cette seule
		// branche, la seule où il dise quelque chose que le fqn ne dit pas.
		$sameUnit = ($eUnitFrom['fqn'] !== NULL) ?
			($eUnitFrom['fqn'] === $eUnitTo['fqn']) :
			($eUnitTo['fqn'] === NULL and $eUnitFrom->is($eUnitTo));

		if($sameUnit) {
			return 1.0;
		}

		$from = self::CONVERSIONS[$eUnitFrom['fqn'] ?? ''] ?? NULL;
		$to = self::CONVERSIONS[$eUnitTo['fqn'] ?? ''] ?? NULL;

		if(
			$from === NULL or
			$to === NULL or
			$from[0] !== $to[0]
		) {
			return NULL;
		}

		return $from[1] / $to[1];

	}


	public static function getPropertiesCreate(?string $origin = NULL): array {

		return ['singular', 'plural', 'short', 'type', 'approximate'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return self::getPropertiesCreate();
	}

	/**
	 * Recopie le référentiel dans la structure, et se rejoue sur une structure qui a déjà ses unités : la contrainte
	 * `(structure, singular)` saute celle qu'elle porte déjà, copiée ou créée par elle sous le même singulier. Le
	 * singulier d'une copie ne change pas (`Unit::acceptUpdate()` refuse une unité qui porte un fqn), donc elle ne se
	 * doublonne jamais sous un autre nom. C'est ce qui permet au bac à sable de garnir les structures de test créées sans
	 * référentiel (`migration/2026-11-23-bac-a-sable-unites.php`).
	 */
	public static function duplicateForStructure(\structure\Structure $eStructure): void {

		$cUnit = Unit::model()
			->select(Unit::getSelection())
			->whereStructure(NULL)
			->getCollection();

		$cUnit->map(function(Unit $eUnit) use($eStructure) {
			$eUnit['id'] = NULL;
			$eUnit['structure'] = $eStructure;
		});

		Unit::model()
			->option('add-ignore')
			->insert($cUnit);

	}

	public static function getOneByStructure(\structure\Structure $eStructure, string $fqn): Unit {

		return Unit::model()
			->select(Unit::getSelection())
			->whereStructure($eStructure)
			->whereFqn($fqn)
			->get();

	}

	/**
	 * Les unités de la structure qui portent l'un des `$fqns`, indexées par leur `fqn`.
	 */
	public static function getByStructureAndFqns(\structure\Structure $eStructure, array $fqns): \Collection {

		return Unit::model()
			->select(Unit::getSelection())
			->whereStructure($eStructure)
			->whereFqn('IN', $fqns)
			->getCollection(index: 'fqn');

	}

	/**
	 * L'unité de vente, par son `fqn`, où se vend une unité de récolte : celle d'une récolte, d'une culture ou du
	 * prévisionnel (`kg`, `unit` ou `bunch`, les mêmes valeurs dans `series\Task`, `series\Cultivation` et
	 * `plant\Forecast`).
	 *
	 * En récolte, `unit` compte des pièces, et la pièce du référentiel des unités de vente est `one`. Le `fqn` `unit` y
	 * est l'« unité », celle que reçoit un produit transformé (`ProductLib::getDefaultUnit()`), sans rapport avec une
	 * récolte.
	 */
	public static function getFqnByHarvestUnit(string $unit): string {

		return match($unit) {
			\plant\Forecast::KG => 'kg',
			\plant\Forecast::BUNCH => 'bunch',
			\plant\Forecast::UNIT => 'one',
		};

	}

	/**
	 * L'unité de récolte où entre une unité de vente, le sens inverse de `getFqnByHarvestUnit()`. NULL pour une unité
	 * de vente qui n'en a pas, dont l'« unité » (`unit`).
	 *
	 * La mercuriale fait autrement, et c'est voulu : `quotation\SuggestionLib::UNITS` range `unit` avec la pièce, parce
	 * que des prix proposés n'ont pas d'autre source (87 suggestions dans 32 structures en dev, mesuré le 2026-12-11).
	 */
	public static function getHarvestUnitByFqn(?string $fqn): ?string {

		return match($fqn) {
			'kg' => \plant\Forecast::KG,
			'bunch' => \plant\Forecast::BUNCH,
			'one' => \plant\Forecast::UNIT,
			default => NULL
		};

	}

	public static function getByStructure(\structure\Structure $eStructure, string|\Sql|null $sort = 'singular', ?string $index = NULL): \Collection {

		return Unit::model()
			->select(Unit::getSelection())
			->whereStructure($eStructure)
			->sort($sort)
			->getCollection(index: $index);

	}

	public static function create(Unit $e): void {

		try {
			parent::create($e);
		} catch(\DuplicateException) {
			Unit::fail('singular.duplicate');
		}

	}

	public static function update(Unit $e, array $properties): void {

		try {
			parent::update($e, $properties);
		} catch(\DuplicateException) {
			Unit::fail('singular.duplicate');
		}

	}

	public static function delete(Unit $e): void {

		$e->expects(['id', 'structure']);

		if(
			\product\Product::model()
				->whereStructure($e['structure'])
				->whereUnit($e)
				->exists() or
			(
				\structure\StructureSetting::hasCommercialisationApp() and
				\selling\ItemLib::existsByUnit($e)
			)
		) {
			Unit::fail('deleteUsed');
			return;
		}

		parent::delete($e);

	}

}
?>
