<?php
namespace media;

class WebsiteBannerLib extends WebsiteMediaLib {

	public function buildElement(): \website\Website {

		$this->connectStructure(fn(\structure\Structure $eStructure) => $eStructure->canCommunication());

		$eWebsite = POST('id', 'website\Website');

		if(
			$eWebsite->empty() or
			\website\Website::model()
				->select('banner', 'structure')
				->get($eWebsite) === FALSE
		) {
			throw new \NotExistsAction('Website');
		}

		if($eWebsite->canWrite() === FALSE) {
			throw new \NotAllowedAction();
		}

		return $eWebsite;

	}

}
?>
