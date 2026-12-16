<?php
namespace structure;

class ProducerSurveyUi {

	// La fenêtre s'ouvre seule au premier passage sur l'accueil, puis le bandeau la repropose tant que le producteur n'a pas répondu
	public static function getAnnouncement(ProducerSurvey $eProducerSurvey): string {

		if(
			$eProducerSurvey->empty() or
			$eProducerSurvey['answeredAt'] !== NULL
		) {
			return '';
		}

		$url = '/structure/producerSurvey:update';

		$h = '<div class="util-tile util-tile-brand">';

			if($eProducerSurvey['isNew']) {
				$h .= '<div onrender="new Ajax.Query().method(\'get\').url(\''.$url.'\').fetch()"></div>';
			}

			$h .= '<h2 class="util-tile-title"><span class="util-icon util-icon-sm util-icon-round util-icon-brand">'.\Asset::svg('main', 'svg/logo-otf.svg').'</span>'.s("Aidez-nous à mieux vous connaitre").'</h2>';
			$h .= '<p>'.s("Quatre questions sur vos réseaux, votre comptabilité et les formations qui vous intéressent.").'</p>';
			$h .= '<a href="'.$url.'" class="btn btn-outline-primary">'.s("Répondre (1 min)").'</a>';
		$h .= '</div>';

		return $h;

	}

	public function update(ProducerSurvey $eProducerSurvey): \Panel {

		$form = new \util\FormUi();

		$h = '<p class="mb-2">'.s("Nous avons quatre questions à vous poser pour nous permettre de comprendre les actions de formation dont vous pourriez avoir besoin pour utiliser le logiciel et dans la conduite de votre ferme.").'</p>';

		$h .= $form->openAjax('/structure/producerSurvey:doUpdate');

			$h .= $form->asteriskInfo();

			$h .= $form->dynamicGroups($eProducerSurvey, ['network*', 'accounting*', 'training', 'funding']);

			$h .= $form->group(
				content: $form->submit(s("Envoyer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-producer-survey-update',
			title: s("Mieux vous connaitre"),
			body: $h
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = ProducerSurvey::model()->describer($property, [
			'network' => s("Êtes-vous membre du réseau bio GAB - GRAB/FRAB - FNAB ?"),
			'accounting' => s("Comment tenez-vous votre comptabilité ?"),
			'training' => s("Seriez-vous intéressé par des formations en visio proposées sur {siteName} ?"),
			'funding' => s("Comment financeriez-vous ces formations ?"),
		]);

		switch($property) {

			case 'network' :
				$d->field = 'yesNo';
				break;

			case 'accounting' :
				$d->field = 'radio';
				$d->values = [
					ProducerSurvey::AFOCG => s("AFOCG"),
					ProducerSurvey::ACCOUNTANT => s("Cabinet comptable"),
					ProducerSurvey::MANAGEMENT_CENTER => s("Centre de gestion"),
					ProducerSurvey::SELF => s("Vous-même"),
					ProducerSurvey::OTHER => s("Autre"),
				];
				$d->attributes = ['columns' => 2, 'required' => TRUE];
				break;

			case 'training' :
				$d->values = [
					ProducerSurvey::CROP => s("Production végétale"),
					ProducerSurvey::ANIMAL => s("Production animale"),
					ProducerSurvey::AGRONOMY => s("Agronomie et environnement"),
					ProducerSurvey::PROCESSING => s("Transformation et qualité"),
					ProducerSurvey::SALES => s("Vente et commercialisation"),
					ProducerSurvey::ACCOUNTING => s("Comptabilité et gestion"),
					ProducerSurvey::STRATEGY => s("Stratégie de la ferme"),
					ProducerSurvey::INSTALLATION => s("Installation et transmission"),
					ProducerSurvey::SOFTWARE => s("Logiciel {siteName}"),
				];
				$d->field = fn(\util\FormUi $form, ProducerSurvey $e) => $form->checkboxes('training[]', $d->values, $e['training'], ['all' => FALSE, 'columns' => 2]);
				$d->labelAfter = \util\FormUi::info(s("Cochez les thématiques qui vous intéressent et ne cochez rien si vous n'êtes pas intéressé."));
				break;

			case 'funding' :
				$d->values = [
					ProducerSurvey::VIVEA => s("Formations finançables par VIVEA"),
					ProducerSurvey::PERSONAL => s("Financement personnel"),
				];
				$d->field = fn(\util\FormUi $form, ProducerSurvey $e) => $form->checkboxes('funding[]', $d->values, $e['funding'], ['all' => FALSE]);
				break;

		}

		return $d;

	}

}
?>
