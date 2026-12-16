<?php
namespace series;

class Slice_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'production';
	// L'usage ne sert qu'à la sentinelle des scopes : la classe n'a aucune route, la répartition des variétés ne sortant qu'imbriquée dans sa culture.
	public string $scopeUsage = 'crops';

	public function __construct() {

		$this->element(
			'series\Slice',
			fn() => [
				'id', 'variety', 'partPercent', 'partArea', 'partLength', 'partPlant', 'partTray'
			]
		);

	}

	public function getNewModel(\ApiData $data): SliceModel {
		throw new \UnsupportedException();
	}

	public function getNewElement(\ApiData $data): Slice {
		throw new \UnsupportedException();
	}

}
?>
