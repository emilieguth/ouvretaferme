<?php
namespace media;

class StructureEmailBannerLib extends MediaLib {

	public function buildElement(): \structure\Configuration {

		$eConfiguration = \POST('id', 'structure\Configuration');

		if($eConfiguration->empty()) {
			throw new \NotExistsAction('Configuration');
		}

		// La ligne se lit dans la structure qui la porte, ouverte avant le droit, qui se juge ensuite sur elle
		\structure\StructureLib::connectByIds(\structure\Configuration::model(), [$eConfiguration['id']]);

		if(
			\structure\Configuration::model()
				->select(\structure\Configuration::getSelection())
				->get($eConfiguration) === FALSE
		) {
			throw new \NotExistsAction('Configuration');
		}

		// L'utilisateur n'est pas le propriétaire de la ferme
		if($eConfiguration->canWrite() === FALSE) {

			// L'utilisateur n'est pas non plus admin
			if(\user\ConnectionLib::isSuper() === FALSE) {
				throw new \NotAllowedAction();
			}

		}

		return $eConfiguration;

	}

}
?>
