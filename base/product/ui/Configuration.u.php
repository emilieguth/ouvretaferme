<?php
namespace product;

class ConfigurationUi {

	public function updateStockNotes(Configuration $eConfiguration): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/product/stock:doUpdateNote', ['autocomplete' => 'off']);

			$h .= $form->hidden('id', $eConfiguration);

			$h .= $form->dynamicField($eConfiguration, 'stockNotes', function($d) {
				$d->attributes['style'] = 'height: 20rem';
			});
			$h .= '<br/>';
			$h .= $form->submit(s("Enregistrer"));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-product-update-stock-notes',
			title: s("Modifier les notes de stock"),
			body: $h
		);

	}

	public function updateProPriceInput(\structure\Structure $eStructure): string {

		$eConfiguration = $eStructure->conf(Configuration::class);

		$form = new \util\FormUi();

		$h = '<div class="mb-2">';
			$h .= $form->openAjax('/product/configuration:doUpdateProPriceInput', ['id' => 'product-configuration-pro-price-input', 'autocomplete' => 'off']);

				$h .= $form->hidden('id', $eConfiguration);

				$h .= $form->group(content: '<h3>'.s("Prix professionnels").'</h3>');

				$h .= $form->dynamicGroup($eConfiguration, 'proPriceInput');

				$h .= $form->group(
					content: $form->submit(s("Enregistrer"))
				);

			$h .= $form->close();
		$h .= '</div>';

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Configuration::model()->describer($property, [
			'proPriceInput' => s("Saisie des prix professionnels"),
		]);

		switch($property) {

			case 'proPriceInput' :
				$excluding = '<h4>'.s("Hors taxes").'</h4>';
				$excluding .= '<ul>';
					$excluding .= '<li>'.s("Vous saisissez les prix tels qu'ils figurent sur vos factures aux professionnels.").'</li>';
				$excluding .= '</ul>';

				$including = '<h4>'.s("Toutes taxes comprises").'</h4>';
				$including .= '<ul>';
					$including .= '<li>'.s("Vous saisissez le prix toutes taxes comprises de vos produits, et Ouvretaferme en déduit le prix hors taxes qu'il enregistre.").'</li>';
					$including .= '<li>'.s("Une facture à un professionnel indique toujours le prix unitaire hors taxes et le total hors taxes de chaque taux de TVA, comme l'exige la loi.").'</li>';
					$including .= '<li>'.s("Le total TTC d'une facture peut s'écarter de quelques centimes de la somme de vos prix TTC, parce que le prix hors taxes de chaque ligne est arrondi au centime avant le calcul de la TVA. Par exemple, 7 kg à 3,00 € TTC avec une TVA à 5,5 % sont facturés 21,01 € TTC au lieu de 21,00 €.").'</li>';
				$including .= '</ul>';

				// Le réglage par défaut vient en premier : les cases suivent `enum`, rangé dans l'ordre du schéma
				$d->enum = [Configuration::EXCLUDING, Configuration::INCLUDING];
				$d->values = [
					Configuration::EXCLUDING => $excluding,
					Configuration::INCLUDING => $including,
				];
				$d->required = TRUE;
				$d->labelAfter = \util\FormUi::info(s("Vos prix déjà enregistrés ne changent pas quand vous changez ce réglage. Les prix particuliers se saisissent toujours toutes taxes comprises."));
				break;

			case 'stockNotes' :
				$d->attributes = [
					'onrender' => 'this.focus();'
				];
				break;

		}

		return $d;

	}

}
?>
