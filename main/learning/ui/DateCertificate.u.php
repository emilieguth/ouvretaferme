<?php
namespace learning;

/**
 * Le panneau des documents de fin de formation d'une date que VIVEA finance (lot G194), ouvert depuis la
 * liste de ses inscrits : le lien du replay, facultatif, et le PDF de VIVEA, puis une ligne par place à
 * servir, rangée sous ce qu'elle demande à l'équipe, et l'e-mail qui partira. Le dépôt redessine le fichier, les pages et le
 * bouton d'envoi (`learning-date-closing-pages`, `learning-date-closing-submit`), jamais le lien saisi.
 */
class DateCertificateUi {

	public function __construct() {

		\Asset::css('learning', 'learning.css');
		\Asset::js('learning', 'learning.js');

	}

	public static function url(DateCertificate $eDateCertificate): string {
		return '/formation/date/certificat/'.$eDateCertificate['id'];
	}

	public static function urlFile(Date $eDate): string {
		return '/formation/date/certificats/'.$eDate['id'];
	}

	public static function urlPanel(Date $eDate): string {
		return '/learning/date:sendClosing?id='.$eDate['id'];
	}

	public static function getFilename(DateEnrollment $eDateEnrollment): string {
		return s("certificat-de-realisation-{value}.pdf", toFqn($eDateEnrollment->getLastName().' '.$eDateEnrollment->getFirstName()));
	}

	public static function getPageFilename(DateCertificate $eDateCertificate): string {
		return s("certificat-vivea-page-{value}.pdf", $eDateCertificate['page']);
	}

	public function getPanel(Date $eDate, array $mail, string $origin = ''): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/date:doSendClosing', ['id' => 'learning-date-closing', 'class' => 'form-columns form-columns-33']);

			$h .= $form->hidden('id', $eDate);

			if($origin !== '') {
				$h .= $form->hidden('origin', $origin);
			}

			// Sans replay, une place sans page ne reçoit rien : le bouton d'envoi se recompte à la saisie, et
			// l'e-mail se redessine sur le lien saisi en entier.
			$h .= $form->dynamicGroup($eDate, 'replayUrl', function(\PropertyDescriber $d) {
				$d->attributes = [
					'oninput' => 'LearningDateCertificate.count()',
					'onchange' => 'LearningDateCertificate.preview()'
				];
			});
			$h .= $form->group(s("Certificats VIVEA"), $this->getFile($eDate));

		$h .= $form->close();

		$h .= $this->getPages($eDate);

		$h .= $this->getMail($eDate, $mail);

		return new \Panel(
			id: 'panel-learning-date-closing',
			title: s("Envoyer les documents de fin de formation"),
			subTitle: DateUi::getDays($eDate).' · '.encode($eDate['course']['name']),
			body: $h,
			footer: $this->getSubmit($eDate)
		);

	}

	/**
	 * L'e-mail que le panneau montre (`DateCertificateLib::getPreviewMail()`), que la saisie du replay
	 * et le dépôt du PDF redessinent (`doClosingPreview`).
	 */
	public function getMail(Date $eDate, array $mail): string {

		[$customize, $test] = DateUi::getSendButtons($eDate, DateEnrollment::CUSTOMIZE_CLOSING, $mail);

		return '<div id="learning-date-closing-mail">'.MailTemplateUi::getSend($customize, $test, $mail).'</div>';

	}

	/**
	 * Le PDF déposé, avec son nombre de certificats et le bouton qui le remplace, ou le bouton qui le
	 * dépose. Le fichier part par `LearningDateCertificate.upload()`, hors du formulaire de l'envoi.
	 */
	public function getFile(Date $eDate): string {

		$eDate->expects(['certificateHash', 'certificateName', 'cDateCertificate', 'closingRecap']);

		$form = new \util\FormUi();

		$attributes = [
			'accept' => 'application/pdf',
			'data-url' => '/learning/date:doUploadCertificates',
			'data-id' => $eDate['id'],
			'data-size-max' => \media\MediaSetting::MAX_ATTACHMENT_SIZE * 1024 * 1024,
			'data-size-error' => \media\AlertUi::getError('attachmentSize'),
			'onchange' => 'LearningDateCertificate.upload(this)',
			// Rattaché à aucun formulaire de la page : l'envoi ne reposte pas le fichier.
			'form' => 'learning-date-closing-upload',
		];

		$h = '<div id="learning-date-closing-file">';

			if($eDate['certificateHash'] === NULL) {
				$h .= $form->fileButton('file', \Asset::icon('paperclip').' '.s("Déposer le PDF reçu de VIVEA"), $attributes);
				$h .= \util\FormUi::info(s("Un seul PDF, une page par stagiaire, {value} Mo au plus", \media\MediaSetting::MAX_ATTACHMENT_SIZE));
			} else {
				$h .= '<div class="util-block util-block-sheet flex-justify-space-between flex-align-center">';
					$h .= '<div class="flex-buttons">';
						$h .= '<a href="'.self::urlFile($eDate).'" data-ajax-download data-waiter>'.\Asset::icon('file-pdf').' '.encode($eDate['certificateName']).'</a>';
						$h .= '<span class="color-muted">'.p("{value} certificat", "{value} certificats", $eDate['cDateCertificate']->count()).'</span>';
					$h .= '</div>';
					$h .= $form->fileButton('file', \Asset::icon('paperclip').' '.s("Remplacer"), $attributes, 'btn-outline-primary', ['class' => 'btn-sm']);
				$h .= '</div>';
				$h .= self::getRecap($eDate['closingRecap']);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un récapitulatif qui ne concorde pas avec les pages, seul point qui demande de vérifier le fichier
	 * avant l'envoi. Les pages font foi, l'envoi reste ouvert.
	 */
	protected static function getRecap(?array $recap): string {

		if($recap === NULL) {
			return '';
		}

		$sentence = NULL;

		if($recap['recap'] === NULL) {
			$sentence = s("Ouvretaferme ne trouve pas le récapitulatif de VIVEA en première page, vérifiez le fichier avant d'envoyer.");
		} else if($recap['recap'] !== $recap['pages']) {
			$sentence = s("Le récapitulatif de VIVEA compte {recap}, Ouvretaferme lit {pages} sur les pages qui suivent, vérifiez le fichier avant d'envoyer.", [
				'recap' => p("{value} stagiaire", "{value} stagiaires", $recap['recap']),
				'pages' => p("{value} nom", "{value} noms", $recap['pages']),
			]);
		} else if($recap['same'] === FALSE) {
			$sentence = s("Le récapitulatif de VIVEA ne nomme pas les mêmes stagiaires que les pages, vérifiez le fichier avant d'envoyer.");
		}

		if($sentence === NULL) {
			return '';
		}

		return '<div class="util-block-warning mt-1">'.$sentence.'</div>';

	}

	/**
	 * Une ligne par place à servir : ce qui attend l'équipe d'abord (même nom, nom non retrouvé quand une
	 * page reste libre), puis les places sans certificat, puis les places retrouvées. Les choix sont des
	 * champs du formulaire de l'envoi (`form`), que le dépôt redessine. Les pages qui ne partent pas
	 * suivent la liste (`getLeft()`).
	 */
	public function getPages(Date $eDate): string {

		$eDate->expects(['cDateCertificate', 'cDateEnrollmentClosing', 'closingLeft']);

		$h = '<div id="learning-date-closing-pages">';

			$cDateEnrollment = $eDate['cDateEnrollmentClosing'];

			if($eDate->acceptClosingSend() and $cDateEnrollment->notEmpty()) {

				$groups = [
					s("À vérifier") => $cDateEnrollment->find(fn(DateEnrollment $e) => $e['closingRequired']),
					s("Sans certificat") => $cDateEnrollment->find(fn(DateEnrollment $e) => $e['closingRequired'] === FALSE and $e['closingState'] !== 'found'),
					s("Retrouvés") => $cDateEnrollment->find(fn(DateEnrollment $e) => $e['closingState'] === 'found'),
				];

				$h .= self::getPagesMissing($eDate, $cDateEnrollment);

				$h .= \main\DesignUi::getTitle('h3', s("Stagiaires").' '.\main\DesignUi::getCounter($cDateEnrollment->count()), class: 'mt-2');

				$h .= '<table class="util-table-stack util-list-cards">';
					$h .= '<thead><tr><th>'.s("Présent").'</th><th>'.s("Certificat").'</th></tr></thead>';
					$h .= '<tbody>';

						foreach($groups as $title => $cDateEnrollmentGroup) {

							if($cDateEnrollmentGroup->empty()) {
								continue;
							}

							$h .= '<tr class="tr-title"><td colspan="2">'.$title.' '.\main\DesignUi::getCounter($cDateEnrollmentGroup->count()).'</td></tr>';

							foreach($cDateEnrollmentGroup as $eDateEnrollment) {
								$h .= $this->getRow($eDateEnrollment, $eDate['replayUrl'] !== NULL);
							}

						}

					$h .= '</tbody>';
				$h .= '</table>';

			}

			$h .= self::getLeft($eDate);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les places finançables dont la page manque au PDF déposé, et qu'aucune page libre ne peut servir
	 * (`DateEnrollment::isClosingPageMissing()`, la règle de la colonne Certificat) : redéposer le PDF
	 * complet de VIVEA leur donne leur certificat.
	 */
	protected static function getPagesMissing(Date $eDate, \Collection $cDateEnrollment): string {

		$names = $cDateEnrollment
			->find(fn(DateEnrollment $e) => $e->isClosingPageMissing($eDate))
			->makeArray(fn(DateEnrollment $e) => $e->getName());

		if($names === []) {
			return '';
		}

		$last = array_pop($names);
		$list = ($names === []) ? $last : s("{list} et {last}", ['list' => implode(', ', $names), 'last' => $last]);

		return '<div class="util-block-warning mt-1">'.p(
			"Il manque la page de {list} dans le PDF de VIVEA. Redéposez le PDF complet pour lui envoyer son certificat.",
			"Il manque les pages de {list} dans le PDF de VIVEA. Redéposez le PDF complet pour leur envoyer leur certificat.",
			count($names) + 1,
			['list' => $list]
		).'</div>';

	}

	/**
	 * Les pages du PDF qui ne partent chez personne, une ligne par page avec sa raison : une page dont
	 * le nom ne désigne aucun stagiaire de la date, une page qui nomme une personne que l'envoi ne sert
	 * pas, une page où aucun nom ne se lit. Rien quand toutes les pages partent.
	 */
	protected static function getLeft(Date $eDate): string {

		$left = $eDate['closingLeft'];

		if($left === []) {
			return '';
		}

		$h = \main\DesignUi::getTitle('h3', s("Pages qui ne partent pas").' '.\main\DesignUi::getCounter(count($left)), class: 'mt-2');

		$h .= '<table class="util-table-stack util-list-cards">';
			$h .= '<thead><tr><th>'.s("Page").'</th><th>'.s("Raison").'</th></tr></thead>';
			$h .= '<tbody>';

				foreach($left as $page => ['eDateCertificate' => $eDateCertificate, 'reason' => $reason]) {

					$h .= '<tr>';
						$h .= '<td>';
							$h .= $eDateCertificate->empty()
								? '<b>'.s("Page {value}", $page).'</b>'
								: '<a href="'.self::url($eDateCertificate).'" data-ajax-download data-waiter><b>'.s("Page {value}", $page).'</b></a>';
							if($eDateCertificate->notEmpty()) {
								$h .= '<div class="util-annotation">'.encode($eDateCertificate['name']).'</div>';
							}
						$h .= '</td>';
						$h .= '<td class="util-table-stack-block">'.match($reason) {
							'served' => s("déjà envoyée"),
							'absent' => s("absent au pointage"),
							'email' => s("sans adresse e-mail"),
							'free' => s("aucun stagiaire de ce nom"),
							'unread' => s("aucun nom lu"),
						}.'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';
		$h .= '</table>';

		return $h;

	}

	/**
	 * Le libellé d'une place qui part sans page suit le lien du replay, saisi ou effacé dans le
	 * panneau : la ligne porte ses deux formes, que `LearningDateCertificate.count()` échange.
	 */
	protected function getRow(DateEnrollment $eDateEnrollment, bool $replay): string {

		$h = '<tr data-closing-state="'.$eDateEnrollment['closingState'].'" data-closing-mailed="'.($eDateEnrollment['closingMailedAt'] === NULL ? '0' : '1').'" data-label-replay="'.encode(self::getReplayLabel($eDateEnrollment, TRUE)).'" data-label-none="'.encode(self::getReplayLabel($eDateEnrollment, FALSE)).'">';

			$h .= '<td>';
				$h .= '<b>'.$eDateEnrollment->getName().'</b>';
				$h .= '<div class="util-annotation">'.implode(' · ', array_filter([
					DateEnrollmentUi::getStructure($eDateEnrollment),
					($eDateEnrollment['vivea'] === NULL) ? '' : DateEnrollmentUi::getViveaWord($eDateEnrollment),
				], fn(string $value) => $value !== '')).'</div>';
			$h .= '</td>';

			$h .= '<td class="util-table-stack-block">';
				$h .= $this->getChoice($eDateEnrollment, $replay);
			$h .= '</td>';

		$h .= '</tr>';

		return $h;

	}

	/**
	 * La page retrouvée, en lien ; sinon la liste des pages que la place peut recevoir, avec « Replay
	 * seul » ou « Sans certificat », vide quand l'envoi attend le choix. Un présent sans page qu'aucune
	 * page libre ne peut servir n'a rien à choisir.
	 */
	protected function getChoice(DateEnrollment $eDateEnrollment, bool $replay): string {

		if($eDateEnrollment['closingState'] === 'found') {
			return '<a href="'.self::url($eDateEnrollment['eDateCertificateFound']).'" data-ajax-download data-waiter>'.\Asset::icon('file-pdf').' '.s("Page {value}", $eDateEnrollment['eDateCertificateFound']['page']).'</a>';
		}

		$badge = match($eDateEnrollment['closingState']) {
			'homonym' => '<span class="badge badge-warning">'.s("Même nom").'</span>',
			'missing' => '<span class="badge badge-warning">'.s("Nom non retrouvé").'</span>',
			'none' => ''
		};

		$cDateCertificate = $eDateEnrollment['cDateCertificateChoice'];

		if($cDateCertificate->empty()) {
			return '<div class="flex-buttons">'.$badge.'<span class="color-muted" data-closing="none">'.self::getReplayLabel($eDateEnrollment, $replay).'</span></div>';
		}

		$values = [DateCertificateLib::REPLAY => self::getReplayLabel($eDateEnrollment, $replay)];

		foreach($cDateCertificate as $eDateCertificate) {
			$values[$eDateCertificate['id']] = s("Page {page} · {name}", ['page' => $eDateCertificate['page'], 'name' => $eDateCertificate['name']]);
		}

		$attributes = [
			'form' => 'learning-date-closing',
			'onchange' => 'LearningDateCertificate.count()',
		];

		if($eDateEnrollment['closingRequired']) {
			$attributes['placeholder'] = s("Choisir sa page");
			$selection = NULL;
		} else {
			$attributes['required'] = TRUE;
			$selection = DateCertificateLib::REPLAY;
		}

		$form = new \util\FormUi();

		$fields = ($badge === '') ? '' : '<span class="input-group-addon util-table-stack-table-only">'.$badge.'</span>';
		$fields .= $form->select('certificate['.$eDateEnrollment['id'].']', $values, $selection, $attributes);

		// La page s'ouvre pour départager deux personnes au même nom : le PDF seul dit laquelle VIVEA certifie.
		if($eDateEnrollment['closingState'] === 'homonym') {
			foreach($cDateCertificate as $eDateCertificate) {
				$fields .= '<a href="'.self::url($eDateCertificate).'" class="btn btn-outline-primary" data-ajax-download data-waiter>'.\Asset::icon('file-pdf').' '.s("Voir la page {value}", $eDateCertificate['page']).'</a>';
			}
		}

		// Le badge ouvre la ligne du choix, dans le groupe de la liste et de « Voir la page » ; en carte, il
		// passe au-dessus du groupe, qui garderait sinon trop peu de largeur à la liste.
		$h = ($badge === '') ? '' : '<div class="mb-1 util-table-stack-card-only">'.$badge.'</div>';

		return $h.$form->inputGroup($fields);

	}

	// Une place qui a déjà reçu le replay ne le reçoit pas une seconde fois sans page neuve, et le
	// garde dans son libellé quand la date n'a plus de lien ; sans replay, une place sans page ne reçoit
	// rien.
	protected static function getReplayLabel(DateEnrollment $eDateEnrollment, bool $replay): string {

		if($eDateEnrollment['closingMailedAt'] !== NULL) {
			return s("Replay déjà envoyé le {value}", \util\DateUi::textual($eDateEnrollment['closingMailedAt'], \util\DateUi::DAY_MONTH));
		}

		return $replay ? s("Replay seul") : s("Sans certificat");

	}

	/**
	 * Le bouton d'envoi, compté en e-mails : grisé tant que le PDF du premier envoi manque
	 * (`Date::acceptClosingSend()`), qu'un choix reste à faire ou que personne n'a rien à recevoir, et
	 * l'annotation qui le suit dit alors pourquoi. Sans replay, une place sans page ne compte pas
	 * (`DateEnrollment::isReplayAwaited()`). `LearningDateCertificate.count()` le recompte à chaque choix et à
	 * chaque saisie du replay, sur les mêmes règles.
	 */
	public function getSubmit(Date $eDate): string {

		$eDate->expects(['replayUrl', 'cDateEnrollmentClosing']);

		$recipients = 0;
		$withCertificate = 0;
		$choices = 0;

		foreach($eDate['cDateEnrollmentClosing'] as $eDateEnrollment) {

			if($eDateEnrollment['closingRequired']) {
				$choices++;
			} else if($eDateEnrollment['closingState'] === 'found') {
				$recipients++;
				$withCertificate++;
			} else if($eDateEnrollment->isReplayAwaited($eDate)) {
				$recipients++;
			}

		}

		$file = $eDate->acceptClosingSend();

		if($file === FALSE) {
			$annotation = s("Déposez d'abord le PDF des certificats de VIVEA.");
		} else if($choices > 0) {
			$annotation = p("{value} choix à faire", "{value} choix à faire", $choices);
		} else if($recipients === 0) {
			$annotation = s("Aucun stagiaire n'a de document à recevoir.");
		} else if($withCertificate > 0) {
			$annotation = p("dont {value} avec son certificat", "dont {value} avec leur certificat", $withCertificate);
		} else {
			$annotation = '';
		}

		// Les libellés du compte, au singulier et au pluriel, que le script recompte en y posant le nombre.
		$h = '<div class="flex-buttons" id="learning-date-closing-submit" data-file="'.($file ? '1' : '0').'" data-nobody="'.encode(s("Aucun stagiaire n'a de document à recevoir.")).'" data-label-one="'.encode(s("Envoyer à {value} stagiaire", '{count}')).'" data-label-many="'.encode(s("Envoyer à {value} stagiaires", '{count}')).'" data-certificates-one="'.encode(s("dont {value} avec son certificat", '{count}')).'" data-certificates-many="'.encode(s("dont {value} avec leur certificat", '{count}')).'" data-choices-one="'.encode(s("{value} choix à faire", '{count}')).'" data-choices-many="'.encode(s("{value} choix à faire", '{count}')).'">';

			$disabled = ($file === FALSE or $choices > 0 or $recipients === 0);

			$h .= '<button type="submit" form="learning-date-closing" class="btn btn-primary" data-waiter'.($disabled ? ' disabled' : '').'>';
				$h .= \Asset::icon('envelope').' <span data-closing="label">'.p("Envoyer à {value} stagiaire", "Envoyer à {value} stagiaires", $recipients).'</span>';
			$h .= '</button>';

			$h .= '<span class="util-annotation" data-closing="annotation">'.$annotation.'</span>';

		$h .= '</div>';

		return $h;

	}

}
?>
