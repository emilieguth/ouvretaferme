<?php
namespace selling;

class Grid extends GridElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'product' => [
				// La structure entière : un prix saisi toutes taxes comprises se convertit et s'affiche au taux
				// de TVA du produit, que le pays de la structure numérote
				'structure' => \structure\StructureElement::getSelection(),
				'unit' => \product\Unit::getSelection(),
				'variantOf' => ['name']
			] + \product\ProductElement::getSelection(),
			'customer' => ['name', 'type', 'destination'],
			'group' => ['name', 'type', 'structure', 'color'],
		];

	}

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	public function canWrite(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	public function getType(): ?string {

		$this->expects(['customer', 'group']);

		if($this['customer']->notEmpty()) {
			return $this['customer']['type'];
		} else if($this['group']->notEmpty()) {
			return $this['group']['type'];
		} else {
			return NULL;
		}

	}

	/**
	 * Le prix personnalisé d'un client ou d'un groupe professionnel, quand la structure saisit ses prix pro
	 * toutes taxes comprises.
	 */
	public function isPriceIncluding(): bool {

		return (
			$this->getType() === Customer::PRO and
			$this['product']->isProPriceIncluding()
		);

	}

	/** Les paliers de ce prix personnalisé qui s'appliquent, cf. `\product\ProductLib::getEffectivePriceSteps()`. */
	public function getEffectivePriceSteps(): array {

		$this->expects(['price', 'priceSteps']);

		return \product\ProductLib::getEffectivePriceSteps($this['priceSteps'], $this['price']);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('customer')
			->replaceCheck(function(Customer $eCustomer): bool {

				return $eCustomer->empty() or Customer::model()
					->select(Customer::getSelection())
					->whereStatus(Customer::ACTIVE)
					->whereStructure($this['structure'])
					->get($eCustomer);

			});

		$l->property('group')
			->replaceCheck(function(CustomerGroup $eCustomerGroup): bool {

				return $eCustomerGroup->empty() or CustomerGroup::model()
					->select(CustomerGroup::getSelection())
					->whereStructure($this['structure'])
					->get($eCustomerGroup);

			})
			->addAfterCheck('orCustomer', function(CustomerGroup $eCustomerGroup, \PropertyList $l): bool {

				if($l->isNew('customer') === FALSE) {
					throw new \Exception('Missing customer');
				}

				if($l->isBuilt('customer') === FALSE) {
					return TRUE;
				}

				return (
					$this['customer']->notEmpty() or
					$eCustomerGroup->notEmpty()
				);

			});

		$l->property('product')
			->addAfterCheck('sellable', function(\product\Product $eProduct): bool {

				if($eProduct->notEmpty()) {

					// Un prix personnalisé porte sur une ligne vendable : posé sur un
					// contenant, il ne s'appliquerait à aucune vente (le calcul cherche la
					// grille sur le produit de la ligne vendue). Même doctrine que
					// Item::product.sellable : fermer d'un coup l'écran, l'API et le POST
					// forgé (relecteur du 2026-09-02, n° 5).
					// La structure entière : la conversion d'un prix saisi toutes taxes comprises y lit le pays
					// qui numérote les taux de TVA
					$selection = \product\ProductElement::getSelection();
					$selection['structure'] = \structure\StructureElement::getSelection();

					return (
						\product\Product::model()
							->select($selection)
							->whereStatus(\product\Product::ACTIVE)
							->get($eProduct) and
						$eProduct->isManipulable() and
						$eProduct->acceptSell() and
						$eProduct->validateProperty('structure', $this['structure'])
					);

				} else {
					return FALSE;
				}

			});

		\product\Configuration::propertyPriceInput($l, 'priceInput');

		$l->property('price')
			->addAfterCast('including', self::convertPriceIncluding());

		$l->property('priceDiscount')
			->addAfterCast('number', function (?string &$priceDiscount): bool {

				// ⚠️ `NULL` autant que `''` : un champ laissé vide poste la chaîne vide, un champ que le
				// formulaire ne rend pas ne poste rien. L'édition rapide du prix est le second cas, et
				// sans cette branche `(float) NULL` vaut 0, donc une remise à 100 %.
				if(
					$priceDiscount === '' or
					$priceDiscount === NULL
				) {
					$priceDiscount = NULL;
				} else {
					$priceDiscount = (float)$priceDiscount;
				}

				return TRUE;

			})
			->addAfterCast('including', self::convertPriceIncluding())
			->addAfterCheck('value', function (?float $priceDiscount, \PropertyList $l): bool {

				// Si pas quick
				if($l->isBuilt('price') === FALSE) {
					return TRUE;
				}

				if($priceDiscount === NULL) {
					return TRUE;
				}
				return $this['price'] > $priceDiscount;

			})
			->addAfterCheck('setValue', function (?float $priceDiscount, \PropertyList $l): bool {

				if($l->isBuilt('price') === FALSE) {
					throw new \PropertySkip();
				}

				// price a déjà été setté
				if($priceDiscount === NULL) {

					$this['priceInitial'] = NULL;
					$l->addBuilt('priceInitial');
					throw new \PropertySkip();

				}

				$this['priceInitial'] = $this['price'];
				$this['price'] = $priceDiscount;
				$l->addBuilt('priceInitial');
				$l->addBuilt('price');

				throw new \PropertySkip();

			});

		$l->property('priceInitial')
			->addAfterCheck('value', function(?float $priceInitial): bool {

				return (
					$priceInitial === NULL or
					$priceInitial > $this['price']
				);

			});

		$l->property('priceSteps')
			// Le même garde-fou que sur le produit et sur l'offre, et pour la même raison : une table
			// qui ne descend pas ferait payer le client davantage parce qu'il achète plus. Suffixes
			// `.prepare` et `.consistency` et non `.check`, qui remplacerait le contrôle de schéma au
			// lieu de s'y ajouter.
			->addAfterCast('format', fn(mixed &$steps) => \product\ProductLib::checkPriceSteps($steps))
			->addAfterCast('including', function(array &$steps, \PropertyList $l): bool {

				if($this->isPriceInputIncluding($l)) {

					foreach($steps as $key => $step) {
						$steps[$key]['price'] = $this['product']->calcPriceExcludingVat($step['price']);
					}

				}

				return TRUE;

			})
			->addAfterCheck('consistency', function(array $steps, \PropertyList $l): bool {

				// Un prix refusé n'est jamais posé sur l'élément, et son refus est déjà levé
				$l->skipIfInvalid('price');

				return \product\ProductLib::checkPriceStepsDecrease($steps, $this['price']);

			});

	}

	/**
	 * Un prix posté toutes taxes comprises se convertit hors taxes, au taux du produit, avant toute
	 * comparaison : le prix remisé et les paliers se comparent au prix enregistré.
	 */
	protected static function convertPriceIncluding(): \Closure {

		return function(?float &$price, \PropertyList $l): bool {

			if(
				$price !== NULL and
				$this->isPriceInputIncluding($l)
			) {
				$price = $this['product']->calcPriceExcludingVat($price);
			}

			return TRUE;

		};

	}

	/**
	 * La valeur postée de `priceInput` décide, le réglage ne fait que l'admettre, comme
	 * `product\Product::isProPriceInputIncluding()`. Le client ou le groupe se construit avant les prix : un
	 * refus ne permet pas de savoir si le prix est professionnel.
	 */
	public function isPriceInputIncluding(\PropertyList $l): bool {

		if(
			$l->isBuilt('priceInput') === FALSE or
			$this['priceInput'] !== \product\Configuration::INCLUDING
		) {
			return FALSE;
		}

		$l->skipIfInvalid(['customer', 'group', 'product']);

		return $this->isPriceIncluding();

	}

}
?>
