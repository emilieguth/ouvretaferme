<?php
namespace amap;

class MediaObserverLib {

	public static function getTypes(): array {

		return [

			'amap-producer-photo' => [
				'class' => 'amap\ProducerPhoto',
				'element' => 'amap\Producer',
				'field' => 'photo',
				'imageFormat' => [
					's' => [600, 300],
					'l' => [1600, 800]
				],
				'imageResizeReference' => ['l'],
				'imageOutputType' => [IMAGETYPE_JPEG],
				'imageMaxLength' => 1600,
				'imageRequiredSize' => 'l'
			],

			'amap-charter' => [
				'class' => 'amap\Charter',
				'element' => 'amap\Configuration',
				'field' => 'charterFile'
			],

		];

	}

}
?>
