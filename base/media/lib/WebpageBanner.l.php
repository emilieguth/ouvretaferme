<?php
namespace media;

class WebpageBannerLib extends WebsiteMediaLib {

	public function buildElement(): \website\Webpage {

		$this->connectStructure(fn(\structure\Structure $eStructure) => $eStructure->canCommunication());

		$eWebpage = POST('id', 'website\Webpage');

		if(
			$eWebpage->empty() or
			\website\Webpage::model()
				->select('banner', 'structure')
				->get($eWebpage) === FALSE
		) {
			throw new \NotExistsAction('Webpage');
		}

		if($eWebpage->canWrite() === FALSE) {
			throw new \NotAllowedAction();
		}

		return $eWebpage;

	}

}
?>
