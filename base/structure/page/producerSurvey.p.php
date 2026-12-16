<?php
new \structure\ProducerSurveyPage(function($data) {

		if(OTF_DEMO) {
			throw new \FailAction('user\User::demo.write');
		}

		\user\ConnectionLib::checkLogged();

	})
	// Le questionnaire de la personne connectée, pour qu'une note puisse y mener par une adresse commune à tous
	->getElement(function() {

		$eUser = \user\ConnectionLib::getOnline();

		if($eUser->isProducer() === FALSE) {
			return new \structure\ProducerSurvey();
		}

		$eProducerSurvey = \structure\ProducerSurveyLib::getOrCreateByUser($eUser);

		// Cette adresse commune mène aussi ceux qui ont déjà répondu, que acceptUpdate refuserait sur une page d'erreur
		if($eProducerSurvey['answeredAt'] !== NULL) {
			throw new RedirectAction(\Lime::getHostUrl().'?success=structure\\ProducerSurvey::answered');
		}

		return $eProducerSurvey;

	})
	->update()
	// Un rechargement redemanderait l'adresse du panneau, qui refuse un questionnaire répondu (acceptUpdate)
	->doUpdate(fn() => throw new RedirectAction(\Lime::getHostUrl().'?success=structure\\ProducerSurvey::updated'));
?>
