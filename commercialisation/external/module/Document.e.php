<?php
namespace external;

class Document extends DocumentElement {

	public function canRead(): bool {

		return \structure\Structure::getConnected()->canSelling();

	}

	public function canWrite(): bool {

		return \structure\Structure::getConnected()->canWriteSelling();

	}

	// Un ticket ne se dépose que là où l'offre qui donne l'import est ouverte (ExternalSetting).
	public function acceptCreate(): bool {

		return ExternalSetting::acceptStructure(\structure\Structure::getConnected());

	}

	// Le client et la date se corrigent jusqu'à l'import (R-33), y compris pendant la lecture pour le client.
	public function acceptUpdate(): bool {

		$this->expects(['status']);
		return in_array($this['status'], [Document::READING, Document::READ], TRUE);

	}

	/**
	 * La base de prix d'une commande lue se choisit jusqu'à l'import, et seulement là où la lecture l'a
	 * offerte (`ReadLib::getPricing()`) : un dépôt-vente, un ticket ou une commande sans montant n'ont
	 * qu'une base, et un document en lecture ne sait pas encore s'il en aura deux. La vente d'un adhérent se
	 * fait toujours au prix de sa feuille.
	 */
	public function acceptUpdatePricing(): bool {

		$this->expects(['pricing']);
		return ($this->acceptImportAlone() and $this['pricing'] !== NULL);

	}

	// La vente d'un adhérent s'abandonne avec sa feuille (`DocumentLib::abandonMembers()`)
	public function acceptAbandon(): bool {

		$this->expects(['status', 'sheet']);

		return (
			in_array($this['status'], [Document::READING, Document::UNREADABLE, Document::FAILED, Document::READ, Document::REFUSED], TRUE) and
			$this['sheet']->empty()
		);

	}

	// Le modèle a lu plusieurs ventes, l'utilisateur dit qu'il n'y en a qu'une (`DocumentLib::rereadAsSingle()`).
	public function acceptRereadAsSingle(): bool {

		$this->expects(['status', 'refusal']);
		return ($this['status'] === Document::REFUSED and $this['refusal'] === Document::SEVERAL);

	}

	// L'émetteur d'une facture lue reste à confirmer quand la lecture ne le reconnaît pas comme la structure (CL-83, `ReadLib::getSellerConfirmed()`).
	public function acceptSeller(): bool {

		$this->expects(['status', 'sellerConfirmed']);
		return ($this['status'] === Document::READ and $this['sellerConfirmed'] === FALSE);

	}

	public function acceptConfirmDate(): bool {

		$this->expects(['status', 'dateDeduced']);
		return ($this['status'] === Document::READ and $this['dateDeduced']);

	}

	/**
	 * Les fichiers d'un document abandonné ne se montrent plus. Ceux d'un document importé se consultent
	 * avec ses lignes jusqu'au ménage, qui les efface un an après le dépôt (`DocumentLib::clean()`), sauf
	 * le PDF d'une facture, qui reste avec sa vente (R-56).
	 */
	public function acceptFiles(): bool {

		$this->expects(['status']);

		return ($this['status'] !== Document::ABANDONED);

	}

	/**
	 * La feuille de distribution d'AmapJ, qui porte la vente de chaque adhérent en documents enfants
	 * (`sheet`), et non l'un de ces enfants.
	 */
	public function isSheet(): bool {

		$this->expects(['software', 'sheet']);
		return ($this['software'] === ReadAmapjLib::SOFTWARE and $this['sheet']->empty());

	}

	// Une feuille importée par adhérent, dont `SheetLib::fillMode()` a posé le mode
	public function isSheetMember(): bool {

		if($this->isSheet() === FALSE) {
			return FALSE;
		}

		$this->expects(['sheetMode']);
		return ($this['sheetMode'] === SheetMapping::MEMBER);

	}

	/**
	 * Les lignes d'un document s'ajoutent, se corrigent et se suppriment jusqu'à l'import, sauf celles d'une
	 * feuille importée par adhérent : les ventes se font des lignes des adhérents, que ces gestes ne changent pas.
	 */
	public function acceptUpdateLines(): bool {

		return ($this->acceptImportAlone() and $this->isSheetMember() === FALSE);

	}

	/**
	 * La vente d'un adhérent ne s'importe que par sa feuille (`ImportLib::importSheet()`), qui fait les ventes de
	 * tous ses adhérents ensemble.
	 */
	public function acceptImportAlone(): bool {

		$this->expects(['sheet']);
		return ($this->acceptImport() and $this['sheet']->empty());

	}

	// Le choix entre une vente par adhérent et une vente pour la feuille, jusqu'à l'import
	public function acceptUpdateSheet(): bool {

		return ($this->acceptImport() and $this->isSheet());

	}

	public function isOrder(): bool {

		$this->expects(['type']);
		return in_array($this['type'], [Document::ORDER, Document::OTHER], TRUE);

	}

	/**
	 * Les profils de produit qu'aucune ligne du document ne reçoit (`MappingLib::PROFILES_EXCLUDED`). Une
	 * facture vend aussi des produits composés et porte des frais de livraison, qui vont à la livraison de
	 * la vente (`ImportLib::buildSale()`) ; un service n'y entre pas plus qu'ailleurs. Un bon de commande et
	 * une feuille AmapJ, avec la vente de chacun de ses adhérents, commandent aussi des paniers composés
	 * (décidé le 2026-12-01), mais pas de frais de livraison : leur vente se construit sans livraison
	 * (`ImportLib::buildSaleOrder()`). Un ticket de balance, un ticket de caisse et un document OTHER
	 * gardent l'exclusion entière.
	 */
	public function getProfilesExcluded(): array {

		$this->expects(['type']);

		return match($this['type']) {
			Document::INVOICE => [\product\Product::SERVICE],
			Document::ORDER => [\product\Product::SERVICE, \product\Product::SHIPPING],
			Document::BALANCE, Document::RECEIPT, Document::OTHER => MappingLib::PROFILES_EXCLUDED,
		};

	}

	public function acceptProfile(string $profile): bool {

		return (in_array($profile, $this->getProfilesExcluded(), TRUE) === FALSE);

	}

	public static function properties(\PropertyList $l): void {

		// Le client de la vente, choisi sur l'écran de vérification (R-47, R-48) : un client actif de la
		// structure, que l'import relit. Aucun client est un état légitime jusqu'à l'import, qui l'attend
		$l->property('customer')
			->replaceCheck(function(\selling\Customer &$eCustomer): bool {

				if($eCustomer->empty()) {
					return TRUE;
				}

				$eCustomer = \selling\Customer::model()
					->select(\selling\Customer::getSelection())
					->whereStructure(\structure\Structure::getConnected())
					->whereStatus(\selling\Customer::ACTIVE)
					->whereMergedTo(NULL)
					->whereId($eCustomer['id'])
					->get();

				return $eCustomer->notEmpty();

			})
			// Sur un ticket lu, un client exonéré se refuse dès qu'on le choisit (R-24b) : l'import le
			// refuserait de toute façon, et l'écran le dirait trop tard
			->addAfterCheck('exempt', function(\selling\Customer $eCustomer): bool {

				$this->expects(['status']);

				// Un ticket qu'on dépose n'a pas encore d'id : seul un ticket lu en a, et des lignes
				if($eCustomer->empty() or $this['status'] !== Document::READ) {
					return TRUE;
				}

				$this->expects(['id']);

				return $this->acceptCustomerVat($eCustomer, round(LineLib::getByDocument($this)->sum('vatAmount'), 2));

			});

		$l->property('date')
			->addAfterCheck('future', fn(?string $date): bool => ($date === NULL or $date <= \Clock::date() or $this->isOrder()));

		$l->property('pricing')
			->required();

	}

	/**
	 * La TVA encaissée au marché fait foi (R-23) : un client que la vente exonère de TVA (intracommunautaire
	 * ou hors UE) l'effacerait de la vente, et la forcer contredirait son réglage. Il est donc refusé pour
	 * un ticket qui porte de la TVA chez une structure assujettie (R-24b). L'exonération se lit par
	 * `SaleLib::fillVat()` sur la vente que l'import construirait, pour ne pas en recopier le critère.
	 * `$vat` est la TVA des lignes, `DocumentLib::getControl()`.
	 */
	public function acceptCustomerVat(\selling\Customer $eCustomer, float $vat): bool {

		$eStructure = \structure\Structure::getConnected();

		if($eStructure->hasVat() === FALSE or $vat === 0.0) {
			return TRUE;
		}

		$eSale = new \selling\Sale([
			'structure' => $eStructure,
			'profile' => \selling\Sale::SALE,
			'shopShared' => FALSE,
			'customer' => $eCustomer,
		]);

		\selling\SaleLib::fillVat($eSale);

		return $eSale['hasVat'];

	}

	// Un ticket lu s'importe une fois, et seulement lu : en lecture, illisible ou abandonné, il n'a pas de lignes (R-12, R-34).
	public function acceptImport(): bool {

		$this->expects(['status']);
		return ($this['status'] === Document::READ);

	}

}
?>
