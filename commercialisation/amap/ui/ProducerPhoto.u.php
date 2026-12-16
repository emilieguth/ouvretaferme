<?php
namespace amap;

class ProducerPhotoUi extends \media\MediaUi {

	/**
	 * Le parent n'est pas appelé : il chargerait le script `amap-producer-photo.js`, alors que celui de
	 * ce type porte le suffixe Ai des fichiers écrits par IA. Le type et les scripts se posent donc ici.
	 */
	public function __construct() {

		$this->type = 'amap-producer-photo';
		$this->settings = \media\MediaSetting::$types[$this->type];
		$this->field = $this->settings['field'];

		\Asset::js('media', 'media.js');
		\Asset::css('media', 'media.css');

		\Asset::js('media', 'amapProducerPhoto.js');

		\Asset::css('media', 'upload.css');
		\Asset::js('media', 'upload.js');

		\Asset::js('media', 'conf.js');

	}

	protected function getCameraContent(\Element $eElement, int|string|null $size = NULL, int|string|null $width = NULL, int|string|null $height = NULL): string {

		$style = '';

		if($eElement['photo'] !== NULL) {
			$style = ' style="background-image: url('.$this->getUrlByElement($eElement, 's').')"';
		}

		return '<div class="media-banner-view media-amap-producer-photo-view"'.$style.'></div>';

	}

}
?>
