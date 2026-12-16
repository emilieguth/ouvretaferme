<?php
namespace company;

class DictionaryItemUi {

	public static function p(string $property): \PropertyDescriber {

		$d = DictionaryItem::model()->describer($property, [
			'natureDecided' => s("Nature"),
		]);

		switch($property) {

			// « Autre nature… » de la liste des désaccords : la liste entière s'ouvre au focus, sans les deux
			// natures des modèles, que la ligne porte déjà
			case 'natureDecided' :
				$d->field = 'autocomplete';
				$d->prepend = \Asset::icon('search');
				$d->inputGroup = ['class' => 'input-group-sm'];
				$d->autocompleteWidth = 'group';
				$d->placeholder = s("Nature");
				$d->autocompleteUrl = NatureAdminUi::URL.':queryNature';
				$d->autocompleteBody = fn(\util\FormUi $form, DictionaryItem $e) => ['id' => $e['id']];
				$d->autocompleteResults = fn(string $nature) => [
					'value' => $nature,
					'itemHtml' => encode(NatureUi::getName($nature)),
					'itemText' => NatureUi::getName($nature),
				];
				$d->attributes = [
					// La saisie se reprend dans le message côté client (`form.js`, `source()`)
					'data-autocomplete-empty' => s("Aucune nature ne correspond à {value}", '« {value} »'),
				];
				break;

		}

		return $d;

	}

}
?>
