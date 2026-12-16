<?php
namespace catalog;

class StructureObserverLib {

	public static function getSchoolModulesExclude(): array {

		return [
			// Une offre pointe la boutique et ses dates, qui ne se copient pas : elle garderait les identifiants de la source.
			'catalog\\Catalog', 'catalog\\Offer',
		];

	}

}
?>
