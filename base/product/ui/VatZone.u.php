<?php
namespace product;

/**
 * Ce que devient la TVA des produits quand l'adresse de la structure change de zone : l'avertissement
 * avant d'enregistrer, puis le bloc qui le confirme. Les deux lisent le même changement
 * (`ProductSetting::getVatZoneChange()`) : les taux qui changent, ceux qui deviennent inconnus, et
 * le taux de départ des nouveaux produits.
 */
class VatZoneUi {

	public function getWarning(array $vatZoneChange): string {

		['vatCountryFrom' => $vatCountryFrom, 'vatCountryTo' => $vatCountryTo, 'changes' => $changes, 'unknown' => $unknown, 'products' => $products, 'allUnknown' => $allUnknown] = $vatZoneChange;

		if($allUnknown) {

			if($products === 0) {
				return '';
			}

			$h = '<div class="util-block-warning">';
				$h .= '<h4>'.p("En enregistrant, la TVA de votre produit sera à reparamétrer.", "En enregistrant, la TVA de vos {value} produits sera à reparamétrer.", $products).'</h4>';
				$h .= '<p>'.p("Ouvretaferme ne connaît pas le taux qui lui revient. Les ventes déjà enregistrées garderont leur taux.", "Ouvretaferme ne connaît pas les taux qui leur reviennent. Les ventes déjà enregistrées garderont leur taux.", $products).'</p>';
			$h .= '</div>';

			return $h;

		}

		if($changes === [] and $unknown === []) {
			return '';
		}

		$h = '<div class="util-block-warning">';

			if($unknown !== []) {
				$h .= '<h4>'.p("En enregistrant, la TVA de {value} produit sera à reparamétrer.", "En enregistrant, la TVA de {value} produits sera à reparamétrer.", $this->countProducts($unknown)).'</h4>';
				$h .= '<p>'.$this->getUnknown($vatCountryFrom, $unknown).($changes === [] ? '' : ' '.$this->getChangesToMainland($changes, future: TRUE).'.').'</p>';
			} else {
				$h .= '<h4>'.s("En enregistrant, vos produits suivront la TVA de {territory}.", ['territory' => $this->getTerritoryOf($vatCountryTo)]).'</h4>';
				$h .= '<p>'.s("{changes}. Les ventes déjà enregistrées garderont leur taux.", ['changes' => $this->getChanges($changes, future: TRUE)]).'</p>';
			}

		$h .= '</div>';

		return $h;

	}

	public function getChange(\structure\Structure $eStructure, array $vatZoneChange): string {

		['vatZoneTo' => $vatZoneTo, 'vatCountryFrom' => $vatCountryFrom, 'vatCountryTo' => $vatCountryTo, 'changes' => $changes, 'unknown' => $unknown, 'products' => $products, 'allUnknown' => $allUnknown, 'startVatRate' => $startVatRate] = $vatZoneChange;

		if($allUnknown) {

			return $this->getTodo(
				$eStructure,
				p("La TVA de votre produit est à reparamétrer.", "La TVA de vos {value} produits est à reparamétrer.", $products),
				p("Ouvretaferme ne connaît pas le taux qui lui revient à votre nouvelle adresse. Les ventes déjà enregistrées gardent leur taux.", "Ouvretaferme ne connaît pas les taux qui leur reviennent à votre nouvelle adresse. Les ventes déjà enregistrées gardent leur taux.", $products),
				$products
			);

		}

		$title = s("Vos produits suivent maintenant la TVA de {territory}.", ['territory' => $this->getTerritoryOf($vatCountryTo)]);

		if($unknown !== []) {

			$help = p("La TVA de {value} produit est à reparamétrer.", "La TVA de {value} produits est à reparamétrer.", $this->countProducts($unknown));
			$help .= ' '.$this->getUnknown($vatCountryFrom, $unknown);
			$help .= $this->getMainlandEnd($changes, $startVatRate);

			return $this->getTodo($eStructure, $title, $help, $this->countProducts($unknown));

		}

		$text = ($vatZoneTo === ProductSetting::VAT_ZONE_FR) ?
			ltrim($this->getMainlandEnd($changes, $startVatRate), ' ') :
			($changes === [] ? '' : $this->getChanges($changes, future: FALSE).'. ').$this->getOverseasEnd($startVatRate);

		$h = '<div class="util-block-success">';
			$h .= '<h4>'.$title.'</h4>';

			if($text !== '') {
				$h .= '<p>'.$text.'</p>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le bloc des produits dont la TVA est à reparamétrer, qui mène à leur liste.
	 */
	protected function getTodo(\structure\Structure $eStructure, string $title, string $help, int $products): string {

		$h = '<div class="util-block-todo">';
			$h .= '<div class="util-block-info-text">';
				$h .= '<div class="util-block-info-title">'.$title.'</div>';
				$h .= '<div class="util-block-info-help">'.$help.'</div>';
			$h .= '</div>';
			$h .= '<div class="util-block-info-actions">';
				$h .= '<a href="'.\structure\StructureUi::urlSellingProductsAll($eStructure).'?vat='.ProductSetting::VAT_UNKNOWN.'" class="btn">'.p("Reparamétrer sa TVA", "Reparamétrer leur TVA", $products).'</a>';
				$h .= '<a onclick="this.closest(\'.util-block-todo\').remove()" class="util-block-info-close">'.\Asset::icon('x-lg').'</a>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les taux d'un DOM qui n'ont pas d'équivalent sûr en métropole : le 2,1 % couvre des produits
	 * qui y sont à 5,5 % ou à 10 % (CGI, art. 296), et l'équivalent du 1,75 % n'est pas connu.
	 */
	protected function getUnknown(int $vatCountryFrom, array $unknown): string {

		$vatRates = array_column($unknown, 'from');

		$h = '';

		if(in_array(2.1, $vatRates, TRUE)) {
			$h .= s("{territory}, le taux de 2,1 % couvre des produits qui sont à 5,5 % ou à 10 % en métropole.", ['territory' => mb_ucfirst($this->getTerritoryIn($vatCountryFrom))]).' ';
			$h .= in_array(1.75, $vatRates, TRUE) ?
				s("Ouvretaferme ne peut pas savoir lequel revient à chacun, ni quel taux remplace le 1,75 %.") :
				s("Ouvretaferme ne peut pas savoir lequel revient à chacun.");
		} else {
			$h .= s("Ouvretaferme ne peut pas savoir quel taux remplace le 1,75 %.");
		}

		return $h;

	}

	/**
	 * La fin d'un retour en métropole : les taux qui y ont un équivalent, puis le taux de départ.
	 */
	protected function getMainlandEnd(array $changes, ?float $startVatRate): string {

		$startVat = ($startVatRate === NULL) ? NULL : s("les nouveaux produits partent de {rate}", ['rate' => \util\TextUi::pc($startVatRate, 2)]);

		if($changes === []) {
			return ($startVat === NULL) ? '' : ' '.mb_ucfirst($startVat).'.';
		}

		$h = ' '.$this->getChangesToMainland($changes, future: FALSE);

		if($startVat !== NULL) {
			$h = s("{changes}, et {startVat}", ['changes' => $h, 'startVat' => $startVat]);
		}

		return $h.'.';

	}

	protected function getOverseasEnd(?float $startVatRate): string {

		if($startVatRate === NULL) {
			return s("Les ventes déjà enregistrées gardent leur taux.");
		}

		return s("Les nouveaux produits partent de {rate}, et les ventes déjà enregistrées gardent leur taux.", ['rate' => \util\TextUi::pc($startVatRate, 2)]);

	}

	/**
	 * « Les 2 produits à 8,5 % passent à 20 % », un taux après l'autre.
	 */
	protected function getChangesToMainland(array $changes, bool $future): string {

		$items = [];

		foreach($changes as ['from' => $from, 'to' => $to, 'products' => $products]) {

			$values = ['value' => $products, 'from' => \util\TextUi::pc($from, 2), 'to' => \util\TextUi::pc($to, 2)];

			$items[] = $future ?
				p("Le produit à {from} passera à {to}", "Les {value} produits à {from} passeront à {to}", $products, $values) :
				p("Le produit à {from} passe à {to}", "Les {value} produits à {from} passent à {to}", $products, $values);

		}

		return $this->getEnumeration($items);

	}

	/**
	 * « 9 produits passent de 5,5 % à 2,1 %, 2 de 10 % à 2,1 % et 2 de 20 % à 8,5 % ».
	 */
	protected function getChanges(array $changes, bool $future): string {

		$items = [];

		foreach($changes as $position => ['from' => $from, 'to' => $to, 'products' => $products]) {

			$values = ['value' => $products, 'from' => \util\TextUi::pc($from, 2), 'to' => \util\TextUi::pc($to, 2)];

			if($position > 0) {
				$items[] = s("{value} de {from} à {to}", $values);
			} else if($future) {
				$items[] = p("{value} produit passera de {from} à {to}", "{value} produits passeront de {from} à {to}", $products, $values);
			} else {
				$items[] = p("{value} produit passe de {from} à {to}", "{value} produits passent de {from} à {to}", $products, $values);
			}

		}

		return $this->getEnumeration($items);

	}

	protected function countProducts(array $changes): int {
		return array_sum(array_column($changes, 'products'));
	}

	/**
	 * Le territoire après « la TVA de ».
	 */
	protected function getTerritoryOf(int $vatCountry): string {

		return match($vatCountry) {
			\user\UserSetting::FR => s("la France métropolitaine"),
			\user\UserSetting::GP => s("la Guadeloupe"),
			\user\UserSetting::MQ => s("la Martinique"),
			\user\UserSetting::RE => s("La Réunion"),
		};

	}

	/**
	 * Le territoire où l'on se trouve, « en Guyane » ou « à La Réunion ».
	 */
	protected function getTerritoryIn(int $vatCountry): string {

		return match($vatCountry) {
			\user\UserSetting::GP => s("en Guadeloupe"),
			\user\UserSetting::MQ => s("en Martinique"),
			\user\UserSetting::RE => s("à La Réunion"),
		};

	}

	private function getEnumeration(array $items): string {

		$last = array_pop($items);

		if($items === []) {
			return $last;
		}

		return s("{list} et {last}", ['list' => implode(', ', $items), 'last' => $last]);

	}

}
?>
