<?php
namespace amap;

class WebsiteObserverLib {

	public static function getWidgets(\website\Website $eWebsite): array {

		return [
			// Ces widgets ne lisent pas leur valeur : une seule lecture vaut pour tous les codes de la page
			'producers' => fn(array $values) => array_fill_keys(array_keys($values), WidgetLib::getProducers($eWebsite)),
			'distributions' => fn(array $values) => array_fill_keys(array_keys($values), WidgetLib::getDistributions($eWebsite)),
			'membership' => fn(array $values) => array_fill_keys(array_keys($values), WidgetLib::getMembership($eWebsite)),
		];

	}

}
?>
