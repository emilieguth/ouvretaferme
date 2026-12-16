<?php
/**
 * Les recettes d'une année civile que Ouvretaferme n'a pas, saisies en un geste pour toutes les catégories
 * (R17, B6-8). L'année est celle du lien d'une carte des seuils (article 75, réel normal) : une année close, jamais
 * l'année en cours.
 */
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->year = REQUEST('year', 'int');

	new \financialYear\Income(['year' => $data->year])->validate('canCreate', 'acceptCreate', fn() => \financialYear\IncomeLib::acceptYear($data->year));

	$data->cIncome = \financialYear\IncomeLib::getByYear($data->year);
	$data->categories = \financialYear\IncomeLib::getCategories($data->cIncome);
	$data->isTurnover = \financialYear\IncomeLib::isTurnover($data->year);

})
	->get('index', function($data) {

		throw new ViewAction($data);

	})
	->post('doUpdate', function($data) {

		$fw = new FailWatch();

		$cIncomeSaved = new Collection();
		$cIncomeDeleted = new Collection();

		foreach($data->categories as $category) {

			$eIncome = $data->cIncome->offsetExists($category) ? $data->cIncome[$category] : new \financialYear\Income([
				'year' => $data->year,
				'incomeCategory' => $category,
			]);

			$properties = \financialYear\Income::getPropertiesByCategory($category);

			// Une carte laissée vide est une catégorie sans recette à dire, et le schéma refuserait la chaîne vide
			// sur deux montants obligatoires. Vidée, elle perd sa ligne. Un seul champ rempli, même secondaire,
			// fait construire la carte entière, pour que l'oubli du HT ou du TTC se dise au lieu de se perdre.
			$propertiesFilled = array_filter($properties, fn(string $property) => (POST($property, 'array', [])[$category] ?? '') !== '');

			if($propertiesFilled === []) {

				if($eIncome->exists()) {
					$cIncomeDeleted[$category] = $eIncome;
				}

				continue;

			}

			$eIncome->buildIndex($properties, $_POST, $category);

			$cIncomeSaved[$category] = $eIncome;

		}

		// Le seuil compare l'activité annexe à la moitié des recettes agricoles : une année sans sa ligne agricole
		// resterait à saisir sur la carte, bien qu'enregistrée.
		if(
			$cIncomeSaved->notEmpty() and
			$cIncomeSaved->offsetExists(\financialYear\Income::AGRICULTURAL) === FALSE
		) {
			\financialYear\Income::fail('amountExcludingVat.agricultural', wrapper: 'amountExcludingVat['.\financialYear\Income::AGRICULTURAL.']');
		}

		$fw->validate();

		\financialYear\IncomeLib::saveYear($data->year, $cIncomeSaved, $cIncomeDeleted);

		throw new ReloadAction('financialYear', 'Income::saved');

	});
?>
