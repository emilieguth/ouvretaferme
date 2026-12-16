<?php
namespace amap;

class ContractProduct extends ContractProductElement {

	/**
	 * Le plafond de lignes d'un contrat. Rien dans le schéma ne le borne, et le POST est
	 * contournable : le refus vit dans le Lib, sur la liste entière et non sur une ligne, donc hors
	 * de `properties()`, dont une étape ne juge jamais qu'une valeur. Le formulaire empêche déjà le
	 * geste. Même forme que `Duty::LIMIT`.
	 *
	 * Deux gardes l'appliquent et cette raison vaut pour les deux : `ContractProductLib::checkLimit()`,
	 * que `createFromInput()` traverse pour le panneau d'ajout, qui n'ajoute qu'une ligne, et
	 * `ContractProductLib::synchronize()` pour la liste postée entière.
	 *
	 * La valeur vient de la planche, qui mesure 8 produits comme cas dur, doublée pour laisser de la
	 * marge sans ouvrir la porte à une liste que l'écran ne saurait plus rendre.
	 */
	const LIMIT = 20;

	/**
	 * Le nombre de produits à partir duquel la marche des produits du tunnel ne les montre plus tous
	 * et les cherche : en deçà, chaque produit que le contrat porte ou peut recevoir y a son rang, coché
	 * ou à cocher (décidé le 2026-11-22). Le compte et sa lecture sont dans
	 * `ContractProductLib::fillCandidates()`.
	 */
	const LIST_MAX = 10;

	/**
	 * Le contrat voyage avec la ligne : les trois portes le lisent, et le prix se résout sur le
	 * couple produit et catalogue que la ligne porte.
	 */
	public static function getSelection(): array {

		return parent::getSelection() + [
			// Le rattachement se charge à deux crans : `Contract::canRead()` pèse la structure
			// productrice **et** le collectif, `acceptCreate()` lit l'état du rattachement. Un délégué
			// nu ferait lever `expects()` dans la porte, pas ici.
			'contract' => ['producer' => ['amap', 'producer', 'status', 'manage'], 'status', 'profile'],
			'product' => ['name', 'description', 'vignette', 'profile', 'vat', 'unit' => \product\Unit::getSelection(), 'private', 'privatePrice', 'privatePriceSteps'],
			'catalog' => ['name', 'type']
		];

	}

	/**
	 * Les portes d'une ligne sont celles de son contrat, déléguées plutôt que recopiées : une seule
	 * règle à un seul endroit, une recopie dériverait sans que rien ne le voie.
	 *
	 * L'écriture d'une ligne est la composition du contrat (`Contract::canCompose()`), et non
	 * `Contract::canWrite()` : le bureau ou le référent à qui le producteur l'a confiée change et retire
	 * une ligne depuis sa roue, sans pour autant archiver ni régler le contrat.
	 *
	 * Le référent ne reprend que la ligne qu'il aurait pu poser : un produit vendu aux particuliers,
	 * au prix de base ou sur une grille aux particuliers. C'est la règle de l'ajout, tenue par
	 * `ContractProductLib::getSellableProductsByContract()` (`wherePrivate()`) et
	 * `getOffersByContract()` (`whereType()`), à garder d'accord avec elle. Une ligne que le
	 * producteur a posée hors de ce cadre, ou dont le produit lui a été réservé après coup, reste à lui.
	 *
	 * ⚠️ Les deux règles ne lisent pas la même colonne : l'ajout filtre `Offer.type`, la reprise lit
	 * `Catalog.type`, que la ligne porte. Elles ne s'accordent que parce qu'une offre de catalogue prend
	 * le type de son catalogue, et que celui-ci ne se modifie pas (`CatalogLib::getPropertiesUpdate()`) ;
	 * rien dans le schéma ne l'impose.
	 *
	 * Rangé dans un `can*` et non dans `acceptWrite()`, alors que le produit et la grille sont des
	 * états : la même ligne reste écrivable par le producteur, et un `accept*` la lui refuserait. Même
	 * raison que `Contract::canDelete()`.
	 */
	public function canRead(): bool {

		$this->expects(['contract']);
		return $this['contract']->canRead();

	}

	public function canWrite(): bool {

		// `catalog` nu : une ligne au prix de base porte un catalogue vide, sans `type` à attendre.
		$this->expects(['contract', 'product' => ['private'], 'catalog']);

		return (
			$this['contract']->canWrite() or
			(
				$this['contract']->canCompose() and
				$this['product']['private'] and
				($this['catalog']->empty() or $this['catalog']['type'] === \catalog\Catalog::PRIVATE)
			)
		);

	}

	/**
	 * ⚠️ La délégation **est** la borne propre, elle ne s'y ajoute pas : « le contrat n'est pas
	 * parti » veut dire `status` en `DRAFT` ou `OPEN`, c'est-à-dire exactement ce que
	 * `Contract::acceptWrite()` refuse déjà. L'écrire une seconde fois ici donnerait deux règles à
	 * tenir d'accord.
	 *
	 * R-13 (B-10) ne la resserre pas ici : la signature recopie le prix et la quantité, donc les
	 * changer ne touche que les signatures à venir. Le retrait d'une formule engagée a sa propre
	 * règle, `ContractProductLib::checkEngaged()`.
	 *
	 * Pas d'`acceptCreate()` qui coupe l'héritage, pour la même raison que `Volunteer` : une ligne
	 * neuve porte son contrat avant toute écriture, `ContractProductLib::synchronize()` le posant
	 * sur chaque élément qu'il construit.
	 */
	public function acceptWrite(): bool {

		$this->expects(['contract']);
		return $this['contract']->acceptWrite();

	}

	public static function properties(\PropertyList $l): void {

		$l->property('product')
			// Un droit pèse l'acteur, jamais la légitimité de ce qui est posté : la liste vendable est
			// celle de la structure productrice, réduite par le Lib.
			->addAfterCheck('sellable', function(\product\Product $eProduct): bool {

				$this->expects(['cProductSellable']);

				return $this['cProductSellable']->offsetExists($eProduct['id']);

			})
			// Devant l'unique, qui lèverait une `DuplicateException` au milieu d'une écriture de masse
			// et laisserait les lignes déjà posées sans message rattaché à leur rang.
			->addAfterCheck('duplicate', function(\product\Product $eProduct): bool {

				$this->expects(['productsPosted']);

				return (count(array_keys($this['productsPosted'], $eProduct['id'], TRUE)) === 1);

			});

		$l->property('catalog')
			->addAfterCheck('attached', function(\catalog\Catalog $eCatalog, \PropertyList $l): bool {

				// Vide veut dire « le prix de base du produit, sans grille » : il n'y a alors aucun couple
				// à vérifier, et c'est le choix coché d'office par le panneau d'ajout.
				// ⚠️ `empty()` et non `=== NULL` : une propriété déléguée nulle arrive en élément vide et
				// jamais en `NULL`, `ModuleModel::cast()` fabriquant l'élément dans son `case 'element'`
				// sans lire la base. Comparée à `NULL`, la garde ne se déclenchait donc jamais : la
				// lecture d'`id` qui suit levait un `Warning` écrit dans le corps avant le JSON de la
				// chaîne ajax, où il casse le `JSON.parse` du client, et l'étape refusait une ligne
				// légitime.
				if($eCatalog->empty()) {
					return TRUE;
				}

				$this->expects(['ccOfferAvailable']);

				$l->skipIfInvalid(['product']);
				$l->expectsBuilt('product');

				return (
					$this['ccOfferAvailable']->offsetExists($eCatalog['id']) and
					$this['ccOfferAvailable'][$eCatalog['id']]->offsetExists($this['product']['id'])
				);

			});

		// Le maximum d'une commande ne passe pas sous son minimum : aucune quantité ne tiendrait entre
		// les deux. Les deux bornes se construisent ensemble, dans cet ordre
		// (`ContractProductLib::getPropertiesQuantity()`).
		$l->property('orderMax')
			->addAfterCheck('belowMinimum', function(?float $orderMax, \PropertyList $l): bool {

				if($orderMax === NULL) {
					return TRUE;
				}

				// ⚠️ skipIfInvalid() d'abord : un minimum refusé n'est pas construit, et expectsBuilt()
				// ajouterait sinon un refus au nom du maximum à celui du minimum.
				$l->skipIfInvalid(['orderMin']);
				$l->expectsBuilt('orderMin');

				return ($this['orderMin'] === NULL or $orderMax >= $this['orderMin']);

			});

	}

	/**
	 * La quantité d'une commande du produit respecte ses bornes, le minimum ne valant que pour qui en
	 * prend : une case vide reste permise (`SubscriptionDistributionProductLib::buildGrid()`).
	 * Rend `orderMin` ou `orderMax`, la borne que la quantité franchit, ou NULL.
	 */
	public function getOrderBoundExceeded(float $number): ?string {

		$this->expects(['orderMin', 'orderMax']);

		if($this['orderMin'] !== NULL and $number < $this['orderMin']) {
			return 'orderMin';
		}

		if($this['orderMax'] !== NULL and $number > $this['orderMax']) {
			return 'orderMax';
		}

		return NULL;

	}

	/**
	 * Le signe du prix de la ligne, posé par `ContractProductLib::applyPrices()`. Une ligne sans prix
	 * n'est ni négative ni positive : elle se refuse ailleurs (`Subscription::product.priced`), et les
	 * deux prédicats sont faux sur elle.
	 */
	public function isPriceNegative(): bool {

		$this->expects(['price']);

		return ($this['price'] !== NULL and $this['price'] < 0);

	}

	public function isPriceZeroOrMore(): bool {

		$this->expects(['price']);

		return ($this['price'] !== NULL and $this['price'] >= 0);

	}

}
?>
