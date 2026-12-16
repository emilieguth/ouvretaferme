<?php
namespace external;

class Line extends LineElement {

	public function canRead(): bool {

		return \structure\Structure::getConnected()->canSelling();

	}

	public function canWrite(): bool {

		return \structure\Structure::getConnected()->canWriteSelling();

	}

	// Une ligne s'ajoute, se corrige et se supprime tant que son ticket est à importer (R-08, R-33).
	public function acceptCreate(): bool {

		$this->expects(['document']);
		return $this['document']->acceptUpdateLines();

	}

	// Elle s'associe jusqu'au même moment, y compris sur une feuille importée par adhérent, dont les ventes
	// prennent les produits. Les lignes d'un adhérent suivent celles de sa feuille
	public function acceptUpdate(): bool {

		$this->expects(['document']);
		return $this['document']->acceptImportAlone();

	}

	public function acceptUpdateLine(): bool {

		$this->expects(['amountIncludingVat', 'document']);

		return (
			$this['document']->acceptUpdateLines() and
			($this->isOrder() === FALSE or $this['amountIncludingVat'] !== NULL)
		);

	}

	/**
	 * D'une feuille importée par adhérent, la TVA d'un article sans produit est la seule valeur que la ligne
	 * donne aux ventes (`SheetLib::writeMember()`) : la feuille n'en imprime aucune, et rien d'autre ne la dit.
	 */
	public function acceptUpdateVat(): bool {

		$this->expects(['free', 'amountIncludingVat', 'document']);

		return (
			$this->acceptUpdate() and
			$this['document']->isSheetMember() and
			$this['free'] and
			$this['amountIncludingVat'] !== NULL and
			\structure\Structure::getConnected()->hasVat()
		);

	}

	// Le prix et la quantité vendue, saisis dans « Vente »
	public function acceptUpdateSale(): bool {

		$this->expects(['document']);
		return $this['document']->acceptUpdateLines();

	}

	public function acceptDelete(): bool {

		$this->expects(['document']);
		return $this['document']->acceptUpdateLines();

	}

	/**
	 * Une unité qui se compte sans se convertir : pièce, botte, barquette, « x 125 g » d'une structure.
	 * Le « x 500 g » commun se convertit en grammes (`UnitLib::CONVERSIONS`), il n'en est pas.
	 */
	public static function isPiece(\product\Unit $eUnit): bool {

		return (
			$eUnit['type'] === \product\Unit::INTEGER and (
				$eUnit['fqn'] === NULL or
				array_key_exists($eUnit['fqn'], \product\UnitLib::CONVERSIONS) === FALSE
			)
		);

	}

	public function isOrder(): bool {

		$this->expects(['document' => ['type']]);
		return $this['document']->isOrder();

	}

	/**
	 * La ligne imprime un montant : son TTC, ou le HT d'une commande ordinaire lue hors taxes sans taux.
	 */
	public function hasAmountRead(): bool {

		$this->expects(['amountIncludingVat', 'amountExcludingVatPrinted']);
		return ($this['amountIncludingVat'] !== NULL or $this['amountExcludingVatPrinted'] !== NULL);

	}

	/**
	 * Le montant lu fait le prix de l'article, sauf sur une commande ordinaire dont la base de prix est le
	 * catalogue (`Document.pricing`). Une ligne sans produit n'a pas de prix au catalogue : elle garde son
	 * montant lu quelle que soit la base.
	 */
	public function isAmountPricing(): bool {

		$this->expects(['free', 'document' => ['pricing']]);

		return (
			$this->hasAmountRead() and (
				$this['free'] or
				$this['document']['pricing'] !== Document::CATALOG
			)
		);

	}

	public function isContentPrinted(): bool {

		$this->expects(['unitPrinted']);
		return ($this['unitPrinted'] !== NULL and preg_match('/[0-9]/', $this['unitPrinted']) === 1);

	}

	public function acceptProduct(\product\Product $eProduct): bool {

		$this->expects(['unit']);
		return ($this->isOrder() or MappingLib::isCompatible($this['unit'], $eProduct));

	}

	// Le profil du produit est de ceux que le document de la ligne reçoit (`Document::getProfilesExcluded()`)
	public function acceptProfile(\product\Product $eProduct): bool {

		$this->expects(['document' => ['type']]);
		return $this['document']->acceptProfile($eProduct['profile']);

	}

	/**
	 * La ligne peut devenir un article sans produit, par le champ vidé comme par la roue : sur une commande ou
	 * une feuille, son prix est le montant lu, qu'aucun catalogue ne remplace (`ImportLib::getItemFree()`).
	 */
	public function acceptFree(): bool {

		$this->expects(['amountIncludingVat']);
		return ($this->isOrder() === FALSE or $this['amountIncludingVat'] !== NULL);

	}

	// « En faire un article sans référence de produit », dans la roue de la ligne
	public function acceptUpdateFree(): bool {

		$this->expects(['free']);
		return ($this['free'] === FALSE and $this->acceptUpdate() and $this->acceptFree());

	}

	// La ligne va aux frais de livraison de la vente, et non à un article (`ImportLib::buildSale()`)
	public function isShipping(): bool {

		return ($this['product']->notEmpty() and $this['product']['profile'] === \product\Product::SHIPPING);

	}

	public static function properties(\PropertyList $l): void {

		// Le produit d'une ligne est l'un de ceux que l'import peut vendre sur son document
		// (`MappingLib::getProducts()`), relu en base avec ce que l'import en lit, puis dans l'unité de la
		// ligne (R-16)
		$l->property('product')
			->replaceCheck(function(\product\Product &$eProduct): bool {

				if($eProduct->empty()) {
					return FALSE;
				}

				$cProduct = MappingLib::getProducts(\structure\Structure::getConnected(), $this['document'], [$eProduct['id']]);

				if($cProduct->offsetExists($eProduct['id']) === FALSE) {
					return FALSE;
				}

				$eProduct = $cProduct[$eProduct['id']];

				return TRUE;

			})
			->addAfterCheck('unit', function(\product\Product $eProduct): bool {

				return $this->acceptProduct($eProduct);

			});

		$l->property('free')
			->addAfterCheck('order', function(bool $free): bool {

				return ($free === FALSE or $this->acceptFree());

			});

		$l->property('quantity')
			->required();

		$l->property('quantitySale')
			->required()
			->addAfterCheck('order', function(float $quantitySale): bool {

				return $this->isOrder();

			})
			->addAfterCheck('zero', function(float $quantitySale): bool {

				return (round($quantitySale, Line::model()->getPropertyDecimal('quantitySale')) !== 0.0);

			});

		$l->property('unitPrice')
			->addAfterCheck('order', function(?float $unitPrice): bool {

				return ($unitPrice === NULL or $this->isOrder());

			});

		// Une unité de la structure, relue avec ce que `MappingLib::isCompatible()` en lit ; aucune
		// unité est un choix, celui d'une ligne dont le document n'imprime pas d'unité reconnue (R-55b)
		$l->property('unit')
			->replaceCheck(function(\product\Unit &$eUnit): bool {

				if($eUnit->empty()) {
					return TRUE;
				}

				$eUnit = \product\Unit::model()
					->select(['id', ...LineLib::UNIT_SELECTION])
					->whereStructure(\structure\Structure::getConnected())
					->whereId($eUnit['id'])
					->get();

				return $eUnit->notEmpty();

			});

		// La TVA lue fait partie du montant de la ligne (R-20) : elle n'en dépasse jamais la valeur. Les
		// montants restent signés, comme la lecture les garde (R-08) : une ligne de retour lue en négatif se
		// corrige sans changer de signe, d'où la comparaison en valeur absolue et aucun plancher à 0. Un
		// montant refusé n'est pas construit, et son refus est déjà dit sur son propre champ. La TVA saisie
		// seule (`acceptUpdateVat()`) se compare au montant de la ligne
		$l->property('amountIncludingVat')
			->addAfterCheck('required', function(?float $amountIncludingVat): bool {

				return ($amountIncludingVat !== NULL or $this->isOrder());

			});

		// Vidée sur une ligne existante, la TVA revient au calcul (`LineLib::update()`)
		$l->property('vatAmount')
			->addAfterCheck('required', function(?float $vatAmount): bool {

				return ($vatAmount !== NULL or $this->isOrder() or $this->exists());

			})
			->addAfterCheck('amount', function(?float $vatAmount, \PropertyList $l): bool {

				if(
					$vatAmount === NULL or
					($l->hasProperty('amountIncludingVat') and $l->isBuilt('amountIncludingVat') === FALSE)
				) {
					return TRUE;
				}

				if($this['amountIncludingVat'] === NULL) {
					return ($vatAmount === 0.0);
				}

				return abs($vatAmount) <= abs($this['amountIncludingVat']);

			});

	}

}
?>
