<?php
namespace asset;

/**
 * L'affectation d'une fiche à l'activité annexe, sur la fiche et dans son panneau (bout 5 du chantier
 * multi-activités, planche 1 : direction A pour la fiche, panneau sans base de calcul).
 *
 * Le panneau suit celui de la révision de la durée, qui vaut lui aussi pour un seul exercice. La catégorie se
 * choisit comme le rangement d'un compte, « Non, activité agricole » en tête ; la part n'apparaît qu'avec une
 * catégorie, et la règle du § 440 se lit sous elle (B5-P7).
 */
class AncillaryUi {

	public function __construct() {
		\Asset::css('asset', 'asset.css');
	}

	/** La valeur de la ligne du résumé de la fiche, et le texte de l'entrée du menu qui ouvre le panneau. */
	public static function getValue(Ancillary $eAncillary, \financialYear\FinancialYear $eFinancialYear): string {

		if($eAncillary->empty()) {
			return s("Non, {value}", \account\AccountUi::getMainActivity($eFinancialYear));
		}

		return s("{category} à {value} %", [
			'category' => \journal\IncomeBookUi::getCategoryName($eAncillary['incomeCategory']),
			'value' => self::getPercent($eAncillary['partPercent']),
		]);

	}

	public static function getMenuEntry(Ancillary $eAncillary): string {

		return $eAncillary->empty() ? s("Affecter à l'activité annexe") : s("Modifier l'affectation");

	}

	public static function url(\structure\Structure $eStructure, Asset $eAsset): string {

		return \structure\StructureUi::urlConnected('/asset/ancillary:create', $eStructure).'&asset='.$eAsset['id'];

	}

	public static function getPercent(float $partPercent): string {

		return \util\TextUi::number($partPercent, NULL);

	}

	/**
	 * Une catégorie qui n'a plus de compte rangé sur l'exercice reste proposée quand la fiche la porte, et le
	 * dit (CL-07).
	 *
	 * @param array<string, bool> $categories la catégorie, et vrai quand elle n'a plus de compte rangé
	 */
	public function create(\structure\Structure $eStructure, Asset $eAsset, Ancillary $eAncillary, array $categories): \Panel {

		$eFinancialYear = $eAncillary['financialYear'];

		$values = [];

		foreach($categories as $category => $isUndeclared) {
			$values[$category] = \journal\IncomeBookUi::getCategoryName($category).($isUndeclared ? ' <small class="color-muted">'.s("plus déclarée").'</small>' : '');
		}

		$form = new \util\FormUi();

		$h = '<div class="util-block">';

			$dialogOpen = $form->openAjax(
				\structure\StructureUi::urlConnected('/asset/ancillary:doCreate', $eStructure),
				['id' => 'panel-asset-ancillary', 'class' => 'panel-dialog']
			);

				$h .= $form->hidden('structure', $eStructure);
				$h .= $form->hidden('asset', $eAsset);

				$h .= $form->dynamicGroup($eAncillary, 'incomeCategory', function(\PropertyDescriber $d) use($values, $eFinancialYear) {
					$d->label .= \account\AncillaryUi::getBetaStamp();
					$d->values = $values;
					$d->placeholder = s("Non, {value}", \account\AccountUi::getMainActivity($eFinancialYear));
				});

				$h .= $form->dynamicGroup($eAncillary, 'partPercent');

				$h .= $form->group(
					'',
					$form->submit(s("Affecter"))
				);

			$h .= $form->close();

		$h .= '</div>';

		return new \Panel(
			id           : 'panel-asset-ancillary',
			title        : s("Activité annexe de <b>{value}</b>", encode($eAsset['description'])),
			documentTitle: s("Activité annexe de {value}", encode($eAsset['description'])),
			subTitle     : s("Exercice {year}, du {start} au {end}", [
				'year' => \financialYear\FinancialYearUi::getYear($eFinancialYear),
				'start' => \util\DateUi::numeric($eFinancialYear['startDate']),
				'end' => \util\DateUi::numeric($eFinancialYear['endDate']),
			]),
			dialogOpen   : $dialogOpen,
			dialogClose  : $form->close(),
			body         : $h,
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Ancillary::model()->describer($property, [
			'incomeCategory' => s("Activité annexe"),
			'partPercent' => s("Part de l'activité annexe"),
		]);

		switch($property) {

			case 'incomeCategory':
				$d->field = 'radio';
				$d->required = FALSE;
				break;

			case 'partPercent':
				[$min, $max] = Ancillary::model()->getPropertyRange('partPercent');
				$d->attributes += ['min' => $min, 'max' => $max, 'step' => 0.01];
				$d->unit = s("%");
				$d->after = \util\FormUi::info(\account\AccountUi::getPartRule());
				break;

		}

		return $d;

	}

}
?>
