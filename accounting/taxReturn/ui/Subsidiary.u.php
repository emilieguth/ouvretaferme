<?php
namespace taxReturn;

class SubsidiaryUi {

	public static function urlCreate(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':createSubsidiary';
	}

	public static function urlUpdate(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Subsidiary $eSubsidiary): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':updateSubsidiary?id='.$eSubsidiary['id'];
	}

	public static function urlDo(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $action): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':'.$action;
	}

	public static function getSiren(string $siren): string {
		return implode("\u{00A0}", str_split($siren, 3));
	}

	public function getList(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Collection $cSubsidiary, bool $isWritable): string {

		$uiTaxReturn = new TaxReturnUi();

		$h = '<div id="tax-return-subsidiaries">';

		if($cSubsidiary->empty()) {

			$buttons = '';

			if($isWritable) {
				$buttons .= '<a href="'.self::urlCreate($eStructure, $eFinancialYear).'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter une filiale").'</a>';
			}

			$empty = \main\DesignUi::getBlockEmpty(
				s("Aucune filiale"),
				s("Cochez la case « Néant » du tableau sur impots.gouv."),
				$buttons
			);

			$h .= $uiTaxReturn->getForm($empty);

		} else {

			$header = \main\DesignUi::getTitle(
				'h3',
				s("Filiales et participations").' '.\main\DesignUi::getCounter($cSubsidiary->count()),
				$isWritable ? '<div><a href="'.self::urlCreate($eStructure, $eFinancialYear).'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter une filiale").'</a></div>' : ''
			);

			$h .= $uiTaxReturn->getForm($header, $this->getTable($eStructure, $eFinancialYear, $cSubsidiary, $isWritable));

		}

		$h .= '</div>';

		return $h;

	}

	protected function getTable(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Collection $cSubsidiary, bool $isWritable): string {

		$h = '<table class="vat-cerfa tax-return-amounts tax-return-partners">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title">'.s("Filiale").'</th>';
					$h .= '<th class="vat-cerfa-title">'.s("SIREN").'</th>';
					$h .= '<th class="vat-cerfa-title">'.s("Adresse").'</th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("Détention").'</th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("Parts ou actions").'</th>';
					$h .= '<th class="vat-cerfa-title"></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cSubsidiary as $eSubsidiary) {

					$name = encode($eSubsidiary['legalName']);

					$h .= '<tr>';
						$h .= '<td class="tax-return-partner">'.($isWritable ? '<a href="'.self::urlUpdate($eStructure, $eFinancialYear, $eSubsidiary).'">'.$name.'</a>' : $name).'</td>';
						$h .= '<td>'.self::getSiren($eSubsidiary['siren']).'</td>';
						$h .= '<td class="tax-return-partner">'.encode($this->getAddress($eSubsidiary)).'</td>';
						$h .= '<td class="vat-cerfa-input text-end">'.\util\TextUi::pc($eSubsidiary['share'], 2, fixed: TRUE).'</td>';
						$h .= '<td class="vat-cerfa-input text-end">'.\util\TextUi::number($eSubsidiary['shares']).'</td>';
						$h .= '<td class="td-min-content">';
							if($isWritable) {
								$h .= $this->getAction($eStructure, $eFinancialYear, $eSubsidiary);
							}
						$h .= '</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	protected function getAction(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Subsidiary $eSubsidiary): string {

		$items = '<a href="'.self::urlUpdate($eStructure, $eFinancialYear, $eSubsidiary).'" class="dropdown-item">'.s("Modifier la filiale").'</a>';
		$items .= '<div class="dropdown-divider"></div>';
		$items .= '<a data-ajax="'.self::urlDo($eStructure, $eFinancialYear, 'doDeleteSubsidiary').'" post-id="'.$eSubsidiary['id'].'" data-confirm="'.s("Supprimer cette filiale de la liasse de l'exercice {year} ?", ['year' => $eFinancialYear->getLabel()]).'" class="dropdown-item">'.s("Supprimer la filiale").'</a>';

		return \main\DesignUi::getGear($items, encode($eSubsidiary['legalName']));

	}

	public function getAddress(Subsidiary $eSubsidiary): string {

		$address = $eSubsidiary['street1'];

		if($eSubsidiary['street2'] !== NULL) {
			$address .= ', '.$eSubsidiary['street2'];
		}

		$address .= ', '.$eSubsidiary['postcode'].' '.$eSubsidiary['city'];

		if($eSubsidiary['country']->isFrance() === FALSE) {
			$address .= ', '.$eSubsidiary['country']['name'];
		}

		return $address;

	}

	public function create(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Subsidiary $eSubsidiary): \Panel {

		return $this->getForm($eStructure, $eFinancialYear, $eSubsidiary, 'doCreateSubsidiary', s("Ajouter une filiale"), s("Ajouter la filiale"));

	}

	public function update(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Subsidiary $eSubsidiary): \Panel {

		return $this->getForm($eStructure, $eFinancialYear, $eSubsidiary, 'doUpdateSubsidiary', s("Modifier une filiale"), s("Enregistrer"));

	}

	protected function getForm(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Subsidiary $eSubsidiary, string $action, string $title, string $submit): \Panel {

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax(self::urlDo($eStructure, $eFinancialYear, $action), [
			'id' => 'tax-return-subsidiary-form',
			'class' => 'panel-dialog',
		]);

		$h = $form->asteriskInfo(NULL);

		if($eSubsidiary->offsetExists('id')) {
			$h .= $form->hidden('id', $eSubsidiary);
		}

		$h .= $form->dynamicGroup($eSubsidiary, 'siren*');
		$h .= $form->dynamicGroup($eSubsidiary, 'legalCategory*');
		$h .= $form->dynamicGroup($eSubsidiary, 'legalName*');
		$h .= $form->dynamicGroup($eSubsidiary, 'share*');
		$h .= $form->dynamicGroup($eSubsidiary, 'shares');
		$h .= $form->addressGroup(s("Adresse").\util\FormUi::asterisk(), '', $eSubsidiary);

		return new \Panel(
			id: 'panel-tax-return-subsidiary',
			title: $title,
			dialogOpen: $dialogOpen,
			dialogClose: $form->close(),
			body: $h,
			footer: $form->submit($submit)
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Subsidiary::model()->describer($property, [
			'legalCategory' => s("Forme juridique"),
			'legalName' => s("Dénomination"),
			'siren' => s("SIREN"),
			'share' => s("Détention"),
			'shares' => s("Nombre de parts ou d'actions"),
			'country' => s("Pays"),
		]);

		switch($property) {

			case 'legalCategory' :
				$d->field = 'select';
				$d->values = AssociateUi::p('legalCategory')->values;
				break;

			case 'siren' :
				\main\PlaceUi::querySiren($d, '');
				break;

			case 'share' :
				$d->unit = '%';
				$d->inputGroup = ['style' => 'width: 10rem'];
				break;

			case 'street1' :
				\main\PlaceUi::queryAddress($d, \structure\Structure::getConnected(), '');
				break;

			case 'country' :
				$d->required = TRUE;
				$d->values = fn(Subsidiary $e) => \user\Country::form();
				$d->attributes = fn(\util\FormUi $form, Subsidiary $e) => [
					'group' => is_array(\user\Country::form())
				];
				break;

		}

		return $d;

	}

}
?>
