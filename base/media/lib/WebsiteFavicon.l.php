<?php
namespace media;

class WebsiteFaviconLib extends WebsiteMediaLib {

	public function buildElement(): \website\Website {

		$this->connectStructure(fn(\structure\Structure $eStructure) => $eStructure->canCommunication());

		$eWebsite = POST('id', 'website\Website');

		if(
			$eWebsite->empty() or
			\website\Website::model()
				->select('favicon', 'structure')
				->get($eWebsite) === FALSE
		) {
			throw new \NotExistsAction('Website');
		}

		// L'utilisateur n'est pas le propriétaire de la ferme
		if($eWebsite->canWrite() === FALSE) {

			// L'utilisateur n'est pas non plus admin
			if(\user\ConnectionLib::isSuper() === FALSE) {
				throw new \NotAllowedAction();
			}

		}

		return $eWebsite;

	}

}
?>
