<?php
namespace plant;

class Tag_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'production';
	public string $scopeUsage = 'library';

	public function __construct() {

		$this->list('plantTagList');

		$this->read('plantTag/{id}');

		$this->element(
			'reference\PlantTag',
			fn() => [
				'id', 'fqn', 'usage', 'name'
			]
		);

	}

	public function getNewModel(\ApiData $data): \reference\PlantTagModel {
		return new \reference\PlantTagModel();
	}

	public function getNewElement(\ApiData $data): \reference\PlantTag {
		return new \reference\PlantTag();
	}

}
?>
