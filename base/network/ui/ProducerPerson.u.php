<?php
namespace network;

/**
 * « Ajouter une ferme » depuis la fiche d'une personne : un seul champ, qui propose les fermes actives du réseau et
 * finit par « Créer « … » », forme de l'autocomplétion des produits de traitement (`\work\ToolUi`).
 */
class ProducerPersonUi {

	public function __construct() {

		\Asset::js('network', 'network.js');

	}

	public function create(ProducerPerson $eProducerPerson): \Panel {

		$ePerson = $eProducerPerson['person'];

		$form = new \util\FormUi();

		$h = $form->openAjax('/network/producerPerson:doCreate', ['id' => 'network-producer-person-create', 'autocomplete' => 'off']);

			$h .= $form->hidden('person', $ePerson);

			$h .= $form->dynamicGroup($eProducerPerson, 'producer');

			$h .= $form->group(
				content: $form->submit(s("Ajouter"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-network-producer-person-create',
			title: s("Ajouter une ferme"),
			body: $h
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = ProducerPerson::model()->describer($property, [
			'producer' => s("Ferme"),
		]);

		switch($property) {

			case 'producer' :
				new ProducerUi()->query($d);
				$d->autocompleteBody = fn(\util\FormUi $form, ProducerPerson $e) => [
					'community' => $e['person']['community']['id'],
					'person' => $e['person']['id']
				];
				$d->attributes = fn(\util\FormUi $form, ProducerPerson $e) => [
					'data-autocomplete-id' => 'network-producer-person-producer',
					'data-community' => $e['person']['community']['id'],
					'data-person' => $e['person']['id']
				];
				break;

		}

		return $d;

	}

}
?>
