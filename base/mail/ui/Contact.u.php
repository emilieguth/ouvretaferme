<?php
namespace mail;

class ContactUi {

	public function __construct() {

		\Asset::js('mail', 'contact.js');
		\Asset::css('mail', 'contact.css');

	}

	public static function urlOptIn(\structure\Structure $eStructure): string {
		return '/optIn/'.$eStructure['id'].'/'.$eStructure->getChecksum();
	}

	public static function unsubscribe(\structure\Structure $eStructure, ?string $email = NULL): string {

		$link = \Lime::getUrl().self::urlOptIn($eStructure);

		if($email !== NULL) {
			$link .= '?input='.urlencode(\main\CryptLib::encrypt($email, 'mail'));
		}

		$h = '<p style="font-size: 90%; border-top: 1px solid #888; margin-top: 30px; padding-top: 15px">';
			// Le lien porte son adresse chiffrée, une chaîne sans espace qui ne se coupe pas : écrite en texte, elle élargissait l'e-mail sur un téléphone
			$h .= s("Vous pouvez <link>vous désinscrire de ces communications par e-mail</link>.", ['link' => '<a href="'.encode($link).'">']);
		$h .= '</p>';

		return $h;

	}

	public function createCollection(\structure\Structure $eStructure): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/mail/contact:doCreateCollection');

			$h .= $form->asteriskInfo();

			$h .= $form->hidden('structure', $eStructure['id']);

			$h .= $form->group(
				s("Adresse e-mail des contacts à ajouter").\util\FormUi::info(s("Vous pouvez ajouter une adresse e-mail par ligne. Les adresses e-mails déjà présentes dans votre liste de contacts seront ignorées.")),
				$form->textarea('emails', attributes: ['placeholder' => s("adresse1@exemple.fr\nadresse2@exemple.fr")]),
				['data-wrapper' => 'email']
			);

			$h .= $form->group(
				self::p('newsletter')->label,
				$form->switch('newsletter', FALSE)
			);

			$h .= $form->group(
				content: $form->submit(s("Ajouter les contacts"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-contact-create',
			title: s("Ajouter des contacts"),
			body: $h
		);

	}

	public function getSearch(\structure\Structure $eStructure, \Search $search): string {

		$form = new \util\FormUi();

		$h = '<div id="contact-search" class="util-block-search '.($search->empty(['source', 'cShop']) ? 'hide' : '').'">';

			$h .= $form->openAjax(\structure\StructureUi::urlCommunicationsContact($eStructure), ['method' => 'get', 'class' => 'util-search']);

				if($search->get('source') === NULL) {

					$h .= $form->searchField($form->text('email', $search->get('email'), ['placeholder' => s("Adresse e-mail")]), s("Adresse e-mail"));
					$h .= $form->searchField($form->select('newsletter', [
						'' => s("Pas de filtre"),
						'yes' => s("Seulement ceux inscrits"),
					], $search->get('newsletter'), ['required' => TRUE]), s("Newsletter"));

				}

				$h .= $form->searchField($form->select('shop', $search->get('cShop'), $search->get('shop')), s("Clients d'une boutique"));

				$h .= $form->searchSubmit(\structure\StructureUi::urlCommunicationsContact($eStructure), TRUE);

			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	public function query(\PropertyDescriber $d, bool $multiple = FALSE) {

		$d->prepend ??= \Asset::icon('at');
		$d->field = 'autocomplete';

		$d->placeholder ??= s("Ajoutez un contact");
		$d->multiple = $multiple;
		$d->wrapper = 'contact';

		$d->autocompleteUrl = '/mail/contact:query';
		$d->autocompleteResults = function(Contact $e) {
			return self::getAutocomplete($e);
		};

	}

	public static function getAutocomplete(Contact $eContact): array {

		\Asset::css('media', 'media.css');
		
		$html = '<div>';
			$html .= encode($eContact['email']);
			$html .= '<br class="hide-xs-down"/>';
			$html .= '<span class="hide-sm-up">  </span>';

			if($eContact['cCustomer']->notEmpty()) {

				$html .= '<small class="color-muted">';

					$position = 0;

					foreach($eContact['cCustomer'] as $eCustomer) {
						if($position++ > 0) {
							$html .= ' / ';
						}
						$html .= encode($eCustomer->getName());
					}

				$html .= '</small>';

			}

		$html .= '</div>';

		return [
			'value' => $eContact['email'],
			'itemHtml' => $html,
			'itemText' => $eContact['email']
		];

	}

	public static function getAutocompleteCreate(\structure\Structure $eStructure): array {

		$item = \Asset::icon('plus-circle');
		$item .= '<div>'.s("Ajouter un nouveau contact").'</div>';

		return [
			'type' => 'link',
			'link' => \structure\StructureUi::urlCommunicationsContact($eStructure),
			'target' => '_blank',
			'itemHtml' => $item
		];

	}

	public function getExport(\structure\Structure $eStructure, \Collection $cContact) {

		$h = '<div class="util-block">';

			$h .= '<h3>'.s("Liste des e-mails").'</h3>';

			$h .= \main\DesignUi::getCallout(
				'info',
				$eStructure->isAmap() ?
					s("Les adhérents qui refusent vos e-mails, ou pour qui vous les avez désactivés, ne sont pas dans cette liste. Un envoi non sollicité, ou un désabonnement refusé, engage votre responsabilité et vous expose à un bannissement à vie de {siteName}.") :
					s("Les clients qui refusent vos e-mails, ou pour qui vous les avez désactivés, ne sont pas dans cette liste. Un envoi non sollicité, ou un désabonnement refusé, engage votre responsabilité et vous expose à un bannissement à vie de {siteName}.")
			);

			$emails = $cContact->getColumn('email');

			if($emails) {
				$h .= '<code id="contact-emails">'.implode(', ', array_map(encode(...), $emails)).'</code>';
				$h .= \util\TextUi::copy('#contact-emails', s("Liste copiée"), s("Copier la liste dans le presse-papier"), 'btn btn-secondary mb-1 mt-1', icon: FALSE);
			} else {
				$h .= '<p class="util-empty">'.s("Aucune adresse e-mail ne correspond aux critères.").'</p>';
			}

			$h .= '<br/><br/>';

			$h .= '<h3>'.($eStructure->isAmap() ?
				s("Lien à donner à vos adhérents pour se désabonner de vos communications") :
				s("Lien à donner à vos clients pour se désabonner de vos communications")
			).'</h3>';
			$h .= '<code>'.\Lime::getUrl().ContactUi::urlOptIn($eStructure).'</code>';

		$h .= '</div>';

		return $h;

	}

	public function getList(\structure\Structure $eStructure, \Collection $cContact, int $nContact, int $page, \Search $search) {

		$h = '';

		if($cContact->empty()) {

			// Au-delà de la dernière page, la structure a des contacts : le constat d'origine reste
			if($nContact > 0) {
				$h .= '<div class="util-empty">'.s("Il n'y a aucun contact à afficher.").'</div>';
				return $h;
			}

			// Sous une recherche, la structure a des contacts : le bloc ne l'invite pas à en ajouter
			if($search->empty(['source', 'cShop']) === FALSE) {
				return \main\DesignUi::getBlockEmpty(s("Aucun contact ne correspond à cette recherche"));
			}

			// Le geste suit le droit du bouton de tête, que la vue retire alors (HeaderUi::getMailing())
			if(new Contact(['structure' => $eStructure])->canCreate() === FALSE) {
				return \main\DesignUi::getBlockEmpty(s("Aucun contact"));
			}

			return \main\DesignUi::getBlockEmpty(
				s("Aucun contact"),
				s("Ajoutez les personnes à qui vous écrivez."),
				'<a href="/mail/contact:createCollection?structure='.$eStructure['id'].'" class="btn btn-primary">'.s("Nouveaux contacts").'</a>'
			);

		}

		if($cContact->count() > 0) {

			$h .= '<div class="mb-1">';
				$h .= '<a data-ajax="/mail/contact:export?structure='.$eStructure['id'].'&'.http_build_query($_GET).'" data-ajax-method="get" class="btn btn-outline-primary" id="contact-export-link">';
					if($search->empty(['source', 'cShop'])) {
						$h .= s("Récupérer les adresses e-mail");
					} else {
						$h .= s("Récupérer les adresses e-mail de cette recherche");
					}
				$h .= '</a>';
			$h .= '</div>';
			$h .= '<div id="contact-export" '.($search->get('source') === 'shop' ? 'onrender="Contact.loadExport()"' : '').'></div>';

		}

		$h .= '<div class="stick-md util-overflow-sm">';

			$h .= '<table class="contact-item-table tr-even">';

				$h .= '<thead class="thead-sticky">';

					$h .= '<tr>';
						$h .= '<th rowspan="2">'.$search->linkSort('email', s("Adresse e-mail")).'</th>';
						$h .= '<th rowspan="2" class="text-center hide-sm-down">'.$search->linkSort('createdAt', s("Depuis"), SORT_DESC).'</th>';
						$h .= '<th rowspan="2" class="text-center">'.s("Consentement<br/>pour recevoir<br/>des e-mails").'</th>';
						$h .= '<th rowspan="2" class="text-center">'.s("Envoyer<br/>des e-mails").'</th>';
						$h .= '<th rowspan="2" class="text-center">'.s("Newsletter").'</th>';
						$h .= '<th rowspan="2" class="hide-xl-down">'.$search->linkSort('lastSent', s("Dernier<br/>e-mail<br/>envoyé"), SORT_DESC).'</th>';
						$h .= '<th colspan="4" class="text-center hide-md-down">'.s("Statistiques depuis le 14 juin 2025 *").'</th>';
						$h .= '<th rowspan="2"></th>';
					$h .= '</tr>';

					$h .= '<tr>';
						$h .= '<th class="text-center hide-md-down">'.$search->linkSort('sent', s("Envoyés"), SORT_DESC).'</th>';
						$h .= '<th class="text-center hide-md-down">'.$search->linkSort('delivered', s("Reçus"), SORT_DESC).'</th>';
						$h .= '<th class="text-center hide-md-down">'.$search->linkSort('opened', s("Lus"), SORT_DESC).'</th>';
						$h .= '<th class="text-center hide-md-down">'.$search->linkSort('blocked', s("Bloqués"), SORT_DESC).'</th>';
					$h .= '</tr>';

				$h .= '</thead>';

				$h .= '<tbody>';

				foreach($cContact as $eContact) {

					$h .= '<tr>';

						$h .= '<td>';
							$h .= '<div class="contact-item-email">'.encode($eContact['email']).'</div>';

							if($eContact['cCustomer']->notEmpty()) {

								$h .= '<div class="util-annotation">';

									$h .= implode(' / ', $eContact['cCustomer']->makeArray(fn(\selling\Customer $eCustomer) => \selling\CustomerUi::link($eCustomer)));
								$h .= '</div>';

							}

							if($eContact['spam'] > 0) {
								$h .= '<div class="util-annotation">'.\Asset::icon('flag').' '.p("{value} e-mail signalé comme indésirable", "{value} e-mails signalés comme indésirables", $eContact['spam']).'</div>';
							}

						$h .= '</td>';

						$h .= '<td class="text-center hide-sm-down">';
							$h .= \util\DateUi::numeric($eContact['createdAt'], \util\DateUi::DATE);
						$h .= '</td>';

						$h .= '<td class="text-center">';
							if($eContact['optIn'] === NULL) {
								$h .= \Asset::icon('question-circle');
							} else if($eContact['optIn'] === TRUE) {
								$h .= '<div class="color-success">'.\Asset::icon('check-circle').' '.s("Acceptation").'</div>';
							} else if($eContact['optIn'] === FALSE) {
								$h .= '<div class="color-danger">'.\Asset::icon('x-circle').' '.s("Refus").'</div>';
							}
						$h .= '</td>';

						if($eContact['optIn'] === FALSE) {
							$h .= '<td class="text-center t-highlight" colspan="2">';
								$h .= '<div class="color-muted">'.s("Impossible").' <small>'.($eStructure->isAmap() ? s("(refus de l'adhérent)") : s("(refus du client)")).'</small></div>';
							$h .= '</td>';
						} else if($eContact['activeCustomer'] === FALSE) {
							$h .= '<td class="text-center t-highlight" colspan="2">';
								$h .= '<div class="color-muted">'.s("Impossible").' <small>'.($eStructure->isAmap() ? s("(adhérent désactivé)") : s("(client désactivé)")).'</small></div>';
							$h .= '</td>';
						} else {

							$h .= '<td class="text-center t-highlight">';
								$h .= $this->toggleActive($eContact);
							$h .= '</td>';
							$h .= '<td class="text-center t-highlight">';
								$h .= $this->toggleNewsletter($eContact);
							$h .= '</td>';

						}

						$h .= '<td class="hide-xl-down">';

							if($eContact['lastSent'] !== NULL) {
								$h .= \util\DateUi::secondToDuration(\Clock::timestamp() - strtotime($eContact['lastSent']), \util\DateUi::AGO, maxNumber: 1);
							} else {
								$h .= '/';
							}

						$h .= '</td>';

						$h .= $this->getStats($eContact);

						$h .= '<td class="td-min-content">';
							$h .= '<a data-ajax="/mail/contact:doDelete" post-id="'.$eContact['id'].'" data-confirm="'.s("Vous allez supprimer un contact. Même supprimé, il est recréé automatiquement dès qu'un e-mail lié à ses commandes doit lui être envoyé. Continuer ?").'" class="btn btn-only-icon btn-outline-primary">'.\Asset::icon('trash').'</a>';
						$h .= '</td>';

					$h .= '</tr>';

				}

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		if($nContact !== NULL and $page !== NULL) {
			$h .= \util\TextUi::pagination($page, $nContact / 100);
		}

		$h .= \main\DesignUi::getCallout('info', s("* Les statistiques d'e-mails reçus, lus et bloqués sont des estimations qui ne sont pas fiables à 100 %."));

		return $h;

	}

	public function getStats(Contact $eContact): string {

		$h = '<td class="contact-item-stat t-highlight hide-md-down">';
			$h .= '<span style="font-size: 1.25rem">'.$eContact['sent'].'</span>';
		$h .= '</td>';

		$h .= '<td class="contact-item-stat t-highlight hide-md-down">';
			if($eContact['sent'] > 0) {
				$h .= '<span>'.$eContact['delivered'].'</span>';
				$h .= '<div class="contact-item-stat-percent">'.\util\TextUi::pc($eContact['delivered'] / $eContact['sent'] * 100).'</div>';
			}
		$h .= '</td>';

		$h .= '<td class="contact-item-stat t-highlight hide-md-down">';
			if($eContact['delivered'] > 0) {
				$h .= '<span>'.$eContact['opened'].'</span>';
				$h .= '<div class="contact-item-stat-percent">'.\util\TextUi::pc($eContact['opened'] / $eContact['delivered'] * 100).'</div>';
			}
		$h .= '</td>';

		$h .= '<td class="contact-item-stat t-highlight hide-md-down">';
			if($eContact['sent'] > 0) {
				$blocked = $eContact['failed'];
				$h .= '<span '.($blocked > 0 ? 'class="color-danger"' : '').'>'.$blocked.'</span>';
				$h .= '<div class="contact-item-stat-percent">'.\util\TextUi::pc($blocked / $eContact['sent'] * 100).'</div>';
			}
		$h .= '</td>';

		return $h;
		
	}

	public function toggleActive(Contact $eContact) {

		return \util\TextUi::switch([
			'id' => 'contact-active-switch-'.$eContact['id'],
			'disabled' => $eContact->canWrite() === FALSE,
			'data-ajax' => $eContact->canWrite() ? '/mail/contact:doUpdateActive' : NULL,
			'post-id' => $eContact['id'],
			'post-active' => $eContact['active'] ? FALSE : TRUE
		], $eContact['active']);

	}

	public function toggleNewsletter(Contact $eContact) {

		return \util\TextUi::switch([
			'id' => 'contact-newsletter-switch-'.$eContact['id'],
			'disabled' => $eContact->canWrite() === FALSE,
			'data-ajax' => $eContact->canWrite() ? '/mail/contact:doUpdateNewsletter' : NULL,
			'post-id' => $eContact['id'],
			'post-newsletter' => $eContact['newsletter'] ? FALSE : TRUE
		], $eContact['newsletter']);

	}

	public function getOpt(Contact $eContact): string {

		$h = '<h3>'.s("Préférences de communication par e-mail").'</h3>';
		$h .= \main\DesignUi::getCallout('info', s("Les préférences d'envoi des e-mails ne s'appliquent qu'aux campagnes de communications que vous faites auprès de {value}. Les e-mails directement liés aux commandes et à la facturation sont toujours envoyés.", ['value' => '<u>'.encode($eContact['email']).'</u>']));

		// Une rangée par préférence, le libellé au-dessus de sa valeur au téléphone.
		$send = ($eContact->getOptIn() === FALSE) ? s("Impossible") : $this->toggleActive($eContact);

		$optIn = match($eContact->getOptIn()) {
			NULL => \Asset::icon('question-circle').' '.s("Pas de consentement explicite"),
			TRUE => '<span class="color-success">'.\Asset::icon('check-circle-fill', ['class' => 'asset-icon-lg']).' '.s("Acceptation explicite de vos communications").'</span>',
			FALSE => '<span class="color-danger">'.\Asset::icon('x-circle-fill', ['class' => 'asset-icon-lg']).' '.s("Refus explicite de vos communications").'</span>'
		};

		$items = \main\DesignUi::getRecordItem(s("Envoyer des communications par e-mail à ce client"), $send, class: 'util-record-item-wide');
		$items .= \main\DesignUi::getRecordItem(s("Consentement donné par le client pour recevoir vos communications par e-mail"), $optIn, class: 'util-record-item-wide');

		$h .= \main\DesignUi::getRecord('<ul class="util-record-list">'.$items.'</ul>', class: 'mb-3');

		if($eContact->getOptIn() === FALSE) {
			$h .= '<div class="util-block-danger mb-2">'.s("Ce client a refusé explicitement de recevoir des e-mails de communication de votre part. Outrepasser ce refus de consentement conduira à l'exclusion de votre structure de la plateforme {siteName}.").'</div>';
		}

		return $h;

	}

	public function updateOptIn(\Collection $cContact): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/mail/contact:doUpdateOptIn');

			$h .= '<h3>'.s("Recevoir les communications des producteurs").'</h3>';

			$h .= \main\DesignUi::getCallout('info', s("Vos producteurs sont susceptibles de vous envoyer des communications par e-mail, selon une fréquence et un contenu qu'ils choisissent eux-mêmes. Vous pouvez choisir de recevoir ces communications ou les refuser."));

			foreach($cContact as $eContact) {

				$h .= $form->group(
					\structure\StructureUi::link($eContact['structure'], TRUE),
					$form->yesNo('structures['.$eContact['structure']['id'].']', $eContact['optIn'] ?? TRUE, [
						'yes' => s("Oui, les recevoir"),
						'no' => s("Ne rien recevoir")
					])
				);

			}

			$h .= $form->group(
				content: $form->submit(s("Enregistrer mes préférences"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-contact-email',
			title: s("Préférences de communication par e-mail"),
			body: $h
		);

	}

	public static function getNewsletterEmail(Contact $eContact): array {

		$content = '<p>'.s("Bonjour,").'</p>';
		$content .= '<p>'.s("Une personne intéressée par votre lettre d'information vient de s'inscrire depuis votre site internet.").'</p>';

		return \main\MailSoftwareUi::format(
			s("Nouvelle inscription à votre lettre d'information"),
			$content,
			facts: [s("Adresse e-mail") => encode($eContact['email'])],
			footer: FALSE
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Contact::model()->describer($property, [
			'email' => s("Adresse e-mail"),
			'newsletter' => s("Inscrire à votre newsletter"),
		]);

		switch($property) {


		}

		return $d;

	}

}
?>
