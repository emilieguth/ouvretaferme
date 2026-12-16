<?php
namespace financialYear;

/**
 * Le panneau de saisie des recettes d'une année civile que Ouvretaferme n'a pas (R17, planche du bout 6) :
 * une carte par catégorie, l'activité agricole d'abord, seule à porter les aides, et « Enregistrer » sous les
 * champs. Il s'ouvre depuis la carte de l'article 75, sur la page de l'exercice.
 */
class IncomeUi {

	public static function url(int $year): string {

		return \structure\StructureUi::urlConnected('/financialYear/income').'&year='.$year;

	}

	/**
	 * @param string[] $categories les catégories proposées, dans l'ordre (`IncomeLib::getCategories()`)
	 * @param \Collection<string, Income> $cIncome les lignes de l'année, par catégorie
	 * @param bool $isTurnover l'année est lue en chiffre d'affaires, par le seuil d'une société à l'impôt sur les sociétés
	 */
	public function update(\structure\Structure $eStructure, int $year, array $categories, \Collection $cIncome, bool $isTurnover): \Panel {

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax(
			\structure\StructureUi::urlConnected('/financialYear/income:doUpdate', $eStructure),
			['id' => 'panel-financial-year-income', 'class' => 'panel-dialog']
		);

		$h = $form->hidden('year', $year);

		$sections = [];

		foreach($categories as $category) {

			$eIncome = $cIncome->offsetExists($category) ? $cIncome[$category] : new Income(['incomeCategory' => $category]);

			$content = '';

			foreach(Income::getPropertiesByCategory($category) as $property) {
				$content .= $isTurnover
					? $form->dynamicGroup($eIncome, $property.'['.$category.']', fn(\PropertyDescriber $d) => $d->label = self::getTurnoverLabel($property))
					: $form->dynamicGroup($eIncome, $property.'['.$category.']');
			}

			$sections[] = [
				'title' => \journal\IncomeBookUi::getCategoryName($category).(in_array($category, Income::ANCILLARY, TRUE) ? \account\AncillaryUi::getBetaStamp() : ''),
				'content' => $content,
			];

		}

		$h .= $form->cards($sections);

		$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$title = $isTurnover ? s("Le chiffre d'affaires de {year}", ['year' => $year]) : s("Les recettes de {year}", ['year' => $year]);

		return new \Panel(
			id           : 'panel-financial-year-income',
			title        : $title,
			documentTitle: $title,
			subTitle     : s("Année civile, du 1er janvier au 31 décembre"),
			dialogOpen   : $dialogOpen,
			dialogClose  : $form->close(),
			body         : $h,
		);

	}

	private static function getTurnoverLabel(string $property): string {

		return match($property) {
			'amountExcludingVat' => s("Chiffre d'affaires HT"),
			'amountIncludingVat' => s("Chiffre d'affaires TTC"),
			'amountTaxableIncludingVat' => s("Dont chiffre d'affaires soumis à la TVA, TTC"),
			'amountSubsidy' => s("Dont aides et subventions"),
		};

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Income::model()->describer($property, [
			'amountExcludingVat' => s("Recettes HT"),
			'amountIncludingVat' => s("Recettes TTC"),
			'amountTaxableIncludingVat' => s("Dont recettes soumises à la TVA, TTC"),
			'amountSubsidy' => s("Dont aides et subventions"),
		]);

		switch($property) {

			case 'amountExcludingVat' :
			case 'amountIncludingVat' :
			case 'amountTaxableIncludingVat' :
			case 'amountSubsidy' :
				$d->type = 'float';
				$d->unit = s("€");
				break;

		}

		return $d;

	}

}
?>
