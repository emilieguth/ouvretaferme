<?php
namespace amap;

/**
 * L'invitation d'un second adhérent : le geste du titulaire sur sa souscription, l'e-mail, et la page
 * du lien où l'invité répond.
 */
class SubscriptionInvitationUi {

	public static function urlCreate(Subscription $eSubscription): string {
		return '/amap/subscriptionInvitation:create?subscription='.$eSubscription['id'];
	}

	public static function urlAnswer(\structure\Structure $eStructure): string {
		return '/amap/'.$eStructure['id'].'/partager';
	}

	/**
	 * Le lien qui répond à l'invitation, jeton compris. Il ne s'écrit que pour l'adresse invitée : dans
	 * l'e-mail, et sur l'accueil du compte qui a vérifié cette adresse.
	 */
	public static function urlInvitation(SubscriptionInvitation $e): string {
		return self::urlAnswer($e['subscription']['contract']['producer']['amap']).'?token='.$e['token'];
	}

	public static function urlAnswerAbsolute(SubscriptionInvitation $e): string {
		return \Lime::getUrl().self::urlInvitation($e);
	}

	/**
	 * Sur la fiche du titulaire : l'invitation qui attend sa réponse, ou la réponse de la précédente.
	 * Le geste qui en envoie une nouvelle est à côté de la fiche signée
	 * (`SubscriptionUi::getMemberRecord()`). Une souscription qui a son second adhérent le dit dans son
	 * résumé, et n'a rien à montrer ici.
	 */
	public function getHolder(SubscriptionInvitation $eSubscriptionInvitationNew, SubscriptionInvitation $eSubscriptionInvitationLast): string {

		$eSubscription = $eSubscriptionInvitationNew['subscription'];

		if($eSubscriptionInvitationNew->canWrite() === FALSE or $eSubscription['customerSecond']->notEmpty()) {
			return '';
		}

		$eSubscriptionInvitationRunning = $eSubscriptionInvitationNew['eSubscriptionInvitationRunning'];

		if($eSubscriptionInvitationRunning->notEmpty()) {
			return $this->getRunning($eSubscriptionInvitationRunning);
		}

		$h = '';

		if($eSubscriptionInvitationLast->notEmpty()) {

			$values = [
				'invitee' => '<b>'.self::getInvitee($eSubscriptionInvitationLast).'</b>',
				'date' => ContractWaitingUi::getDay($eSubscriptionInvitationLast['expiresAt'])
			];

			$answer = match($eSubscriptionInvitationLast['status']) {
				SubscriptionInvitation::DECLINED => $eSubscriptionInvitationLast['membershipRequest']->empty() ?
					s("{invitee} ne partage pas ce contrat.", $values) :
					s("Le bureau n'a pas accepté l'adhésion de {invitee}, le contrat n'est pas partagé.", $values),
				SubscriptionInvitation::SENT => s("Votre invitation à {invitee} a expiré le {date} sans réponse.", $values),
				SubscriptionInvitation::ASKED, SubscriptionInvitation::ACCEPTED, SubscriptionInvitation::CANCELED => NULL
			};

			if($answer !== NULL) {
				$h .= '<div class="util-block-info mb-2">'.$answer.'</div>';
			}

		}

		return $h;

	}

	protected function getRunning(SubscriptionInvitation $e): string {

		$h = '<div class="util-block-info mb-2">';

			$values = [
				'invitee' => '<b>'.self::getInvitee($e).'</b>',
				'date' => ContractWaitingUi::getDay($e['expiresAt'])
			];

			$h .= match($e['status']) {
				SubscriptionInvitation::SENT => ($e['shareRefusal'] === NULL) ?
					s("Votre invitation à {invitee} attend sa réponse jusqu'au {date}.", $values) :
					self::getShareRefusalReason($e['shareRefusal'], $e['subscription']['contract']['producer']['producer']['name']).' '.s("{invitee} ne peut plus accepter votre invitation.", $values),
				SubscriptionInvitation::ASKED => s("{invitee} accepte votre invitation et attend que le bureau accepte son adhésion.", $values)
			};

			if($e->assertCancel()) {

				$confirm = match($e['status']) {
					SubscriptionInvitation::SENT => s("Retirer cette invitation ? Le lien de l'e-mail ne servira plus, et vous pourrez en envoyer une autre."),
					SubscriptionInvitation::ASKED => s("Retirer cette invitation ? Le contrat ne sera pas partagé, même si le bureau accepte l'adhésion, et vous pourrez en envoyer une autre.")
				};

				$h .= '<div class="mt-1">';
					$h .= '<a data-ajax="/amap/subscriptionInvitation:doCancel" post-id="'.$e['id'].'" class="btn btn-outline-primary btn-sm" data-confirm="'.$confirm.'">'.s("Retirer l'invitation").'</a>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'invité, nommé par sa demande d'adhésion dès qu'il a accepté, et par l'adresse de l'invitation
	 * tant qu'il n'a pas répondu ou qu'il a refusé sans demande.
	 */
	protected static function getInvitee(SubscriptionInvitation $e): string {

		if($e['membershipRequest']->empty()) {
			return encode($e['email']);
		}

		return encode($e['membershipRequest']['firstName'].' '.$e['membershipRequest']['lastName']);

	}

	/**
	 * Sur l'accueil de l'invité, un rang par invitation dans la tuile des invitations aux structures
	 * (`structure\InviteUi::getPending()`) : l'e-mail n'est pas le seul endroit où la retrouver.
	 */
	public function getPending(\Collection $cSubscriptionInvitation): string {

		$h = '';

		foreach($cSubscriptionInvitation as $eSubscriptionInvitation) {

			$eSubscription = $eSubscriptionInvitation['subscription'];
			$eContract = $eSubscription['contract'];
			$eStructureAmap = $eContract['producer']['amap'];

			$body = '<div>'.s("{holder} vous invite à partager sa souscription au contrat {contract} de {producer}.", [
				'holder' => encode($eSubscription['customer']->getName()),
				'contract' => encode($eContract['name']),
				'producer' => encode($eContract['producer']['producer']['name'])
			]).'</div>';
			$body .= '<div class="util-annotation">'.s("L'invitation vaut jusqu'au {value}.", ContractWaitingUi::getDay($eSubscriptionInvitation['expiresAt'])).'</div>';

			$doors = '<a href="'.self::urlInvitation($eSubscriptionInvitation).'" class="btn btn-sm btn-outline-primary">'.s("Voir l'invitation").'</a>';
			$doors .= '<a data-ajax="'.self::urlAnswer($eStructureAmap).'/:doDecline" post-token="'.encode($eSubscriptionInvitation['token']).'" class="btn btn-sm btn-outline-primary" data-confirm="'.s("Ne pas partager ce contrat ? Le lien de l'e-mail ne servira plus.").'">'.s("Refuser").'</a>';

			$h .= new \structure\InviteUi()->getPendingItem($eStructureAmap, $body, $doors);

		}

		return $h;

	}

	public function create(SubscriptionInvitation $e): \Panel {

		$eSubscription = $e['subscription'];

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/subscriptionInvitation:doCreate');

			$h .= $form->hidden('subscription', $eSubscription);

			$h .= $form->dynamicGroup($e, 'email');
			$h .= $form->dynamicGroup($e, 'pickup');

			if($e['eConfiguration']['membershipPer'] === Configuration::HOUSEHOLD) {
				$h .= $form->dynamicGroup($e, 'household');
			}

			$h .= '<p class="util-helper">'.s("Vous continuez de régler seul la souscription.").'</p>';

			$h .= $form->group(content: $form->submit(s("Envoyer l'invitation")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-subscription-invitation',
			title: s("Inviter un second adhérent"),
			subTitle: encode($eSubscription['contract']['name']),
			body: $h
		);

	}

	/** La page du lien quand il ne mène plus à rien : la même pour un jeton inconnu, échu ou déjà suivi. */
	public function getExpired(): string {

		return '<div class="util-block-info">'.s("Ce lien ne sert plus. L'invitation a reçu sa réponse, son auteur l'a retirée, ou elle a expiré.").'</div>';

	}

	/**
	 * La page d'un lien encore valide dont la souscription ne se partage plus depuis l'envoi : l'invité
	 * apprend la vraie raison, qu'aucun geste de sa part ne lève. La phrase est celle du refus de ses
	 * réponses, postées depuis une page restée ouverte.
	 */
	public function getShareRefusal(SubscriptionInvitation $e): string {

		return '<div class="util-block-info">'.AlertUi::getError('SubscriptionInvitation::'.$e['shareRefusal'], ['producer' => $e['subscription']['contract']['producer']['producer']['name']]).'</div>';

	}

	/**
	 * Ce qui empêche la souscription de se partager (`SubscriptionInvitation::getShareRefusal()`), en une
	 * phrase que l'invité et le titulaire lisent avant celle qui les concerne.
	 */
	public static function getShareRefusalReason(string $shareRefusal, string $producer): string {

		return match($shareRefusal) {
			'status.closed' => s("L'AMAP est fermée."),
			'producer.retired' => s("{producer} ne fait plus partie de l'AMAP.", ['producer' => encode($producer)]),
			'subscription.stopped' => s("Cette souscription est arrêtée."),
			'subscription.ended' => s("Cette souscription est terminée.")
		};

	}

	/**
	 * Le lien suivi sans compte, ou avec le compte d'une autre adresse. L'adresse invitée s'affiche :
	 * celui qui a le lien l'a reçu à cette adresse, et c'est avec elle qu'il répond.
	 */
	public function getOtherAccount(SubscriptionInvitation $e, bool $logged, string $url): string {

		$h = '<div class="util-block-info">';

			$h .= '<p>'.s("Cette invitation s'adresse à {email}. Pour y répondre, connectez-vous avec cette adresse, ou créez un compte avec elle.", ['email' => '<b>'.encode($e['email']).'</b>']).'</p>';

			$h .= '<div class="flex-buttons">';

				if($logged) {
					$h .= '<a data-ajax="/user/log:out" post-redirect="'.encode($url).'" class="btn btn-primary">'.s("Changer de compte").'</a>';
				} else {
					$h .= '<a href="/user/log:form?redirect='.urlencode($url).'" class="btn btn-primary">'.s("Me connecter").'</a>';
					$h .= '<a href="/inscription/client?redirect='.urlencode($url).'" class="btn btn-outline-primary">'.s("Créer mon compte").'</a>';
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La carte de l'invité : le contrat, le partage choisi par le titulaire, ce que l'adhésion demande,
	 * et les réponses. Une adhésion à prendre d'abord se demande sur la carte quand le collectif reçoit
	 * les demandes en ligne (`getAsk()`), et ne laisse que le refus sinon.
	 *
	 * Une seule racine, que la demande d'adhésion remplace par ce qui suit (`getAsked()`) : la page
	 * garde son titre et ce qui situe l'invité.
	 */
	public function getAnswer(SubscriptionInvitation $e, ?string $dateFirst, MembershipRequest $eMembershipRequest): string {

		$eSubscription = $e['subscription'];
		$eContract = $eSubscription['contract'];
		$eStructureAmap = $eContract['producer']['amap'];

		$holder = encode($eSubscription['customer']->getName());

		$pair = fn(string $label, string $value) => '<div class="util-presentation-row"><dt>'.$label.'</dt><dd>'.$value.'</dd></div>';

		$h = '<div id="amap-subscription-invitation-answer">';

		$h .= '<p>'.s("{holder} vous invite à partager sa souscription au contrat {contract} de {producer}.", [
			'holder' => '<b>'.$holder.'</b>',
			'contract' => '<b>'.encode($eContract['name']).'</b>',
			'producer' => encode($eContract['producer']['producer']['name'])
		]).'</p>';

		$h .= '<div class="util-block stick-xs">';
			$h .= '<dl class="util-presentation util-presentation-2">';

				// Une formule sans image n'a pas de vignette : le disque gris de `getVignette()` n'en dit rien.
				if($eContract['profile'] === Contract::SEASON_BASKET) {
					$h .= $pair(s("Produit"), ($eSubscription['product']['vignette'] === NULL ? '' : \product\ProductUi::getVignette($eSubscription['product'], '1.5rem', public: TRUE).' ').SubscriptionUi::getFormula($eSubscription));
				}

				$h .= $pair(s("Point de retrait"), '<span class="text-break">'.encode($eSubscription['shopPoint']['name']).'</span>');

				$pickup = match($e['pickup']) {
					SubscriptionInvitation::ALTERNATE => s("Chacun une distribution sur deux, {holder} la première", ['holder' => $holder]),
					SubscriptionInvitation::EITHER => s("L'un ou l'autre, à chaque distribution")
				};

				if($dateFirst !== NULL) {
					$pickup .= '<br/>'.s("À partir du {value}", ContractWaitingUi::getDay($dateFirst));
				}

				$h .= $pair(s("Retrait"), $pickup);

				$h .= $pair(s("Règlement"), s("{holder} règle la souscription", ['holder' => $holder]));

				if($e['householdCovered']) {
					$h .= $pair(s("Adhésion"), s("Couverte par l'adhésion de {holder}, du même ménage", ['holder' => $holder]));
				} else if($e['membershipAskable']) {
					$h .= $pair(s("Adhésion"), s("Vous demandez à adhérer à {value}, le partage commence quand le bureau accepte", encode($eStructureAmap['name'])));
				} else if($e['membershipNeeded']) {
					$h .= $pair(s("Adhésion"), s("Pour partager ce contrat, il faut adhérer à {value}", encode($eStructureAmap['name'])));
				}

				$h .= $pair(s("Rappels"), s("Vous les recevez aussi"));

				$h .= $pair(s("Permanences"), s("Chacun assure celles que demande la charte"));

			$h .= '</dl>';
		$h .= '</div>';

		if($e['emailVerificationAsked']) {

			$h .= '<div class="util-block-info">';
				$h .= '<p>'.s("Si vous adhérez déjà à {value}, confirmez votre adresse e-mail pour retrouver votre adhésion.", encode($eStructureAmap['name'])).'</p>';
				$h .= '<a data-ajax="/user/verify:doSend" class="btn btn-outline-primary">'.s("Recevoir le mail de confirmation").'</a>';
			$h .= '</div>';

		}

		$decline = '<a data-ajax="'.self::urlAnswer($eStructureAmap).'/:doDecline" post-token="'.encode($e['token']).'" class="btn btn-outline-primary" data-confirm="'.s("Ne pas partager ce contrat ? Le lien ne servira plus.").'">'.s("Je ne le partage pas").'</a>';

		if($e['membershipAskable']) {
			$h .= $this->getAsk($e, $eMembershipRequest, $decline);
		} else {

			$h .= '<div class="flex-buttons">';

				if($e['membershipNeeded'] === FALSE) {
					$h .= '<a data-ajax="'.self::urlAnswer($eStructureAmap).'/:doAccept" post-token="'.encode($e['token']).'" class="btn btn-primary">'.s("Accepter").'</a>';
				}

				$h .= $decline;

			$h .= '</div>';

		}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La demande d'adhésion de l'invité, sur la même carte que le partage : ce que le formulaire public
	 * demande et que son compte ne dit pas, les champs que le collectif ouvre, charte comprise, et la
	 * cotisation. L'adresse ne se demande pas, c'est celle de l'invitation.
	 */
	protected function getAsk(SubscriptionInvitation $e, MembershipRequest $eMembershipRequest, string $decline): string {

		$eStructureAmap = $e['subscription']['contract']['producer']['amap'];
		$eConfiguration = $e['eConfiguration'];

		// Sur une colonne : la charte et la cotisation suivent le tableau du partage, et une colonne de
		// libellés vide les décalerait de son tiers.
		$form = new \util\FormUi(['columns' => 1]);
		$uiMembershipRequest = new MembershipRequestUi();

		$h = $form->openAjax(self::urlAnswer($eStructureAmap).'/:doAsk');

			$h .= $form->hidden('token', $e['token']);

			// Tout ce qui se demande ici est obligatoire au schéma : la liste sert aussi à `build()`, qui ne
			// connaît pas l'astérisque, d'où la marque posée au rendu.
			if($eMembershipRequest['propertiesAsked'] !== []) {
				$h .= $form->dynamicGroups($eMembershipRequest, array_map(fn(string $property) => $property.'*', $eMembershipRequest['propertiesAsked']));
			}

			$h .= $uiMembershipRequest->getFields($form, $eStructureAmap, $eConfiguration, $eMembershipRequest);

			if($eMembershipRequest['membershipAsked']) {
				$h .= $uiMembershipRequest->getMembership($form, $eConfiguration, $eMembershipRequest);
			}

			$h .= '<div class="flex-buttons">';
				$h .= $form->submit(s("Accepter et demander à adhérer"));
				$h .= $decline;
			$h .= '</div>';

		$h .= $form->close();

		return $h;

	}

	/** Ce que l'invité lit après sa demande, à la place de la carte : la suite, dont le premier temps est au bureau. */
	public function getAsked(SubscriptionInvitation $e): string {

		$eSubscription = $e['subscription'];
		$eStructureAmap = $eSubscription['contract']['producer']['amap'];

		$h = '<div id="amap-subscription-invitation-answer">';

			if($e['membershipRequestKept']) {
				$sent = s("Le bureau de {value} a déjà reçu votre demande d'adhésion, c'est elle qui accompagne votre réponse.", encode($eStructureAmap['name']));
			} else {
				$sent = s("Le bureau de {value} a reçu votre demande d'adhésion.", encode($eStructureAmap['name']));
			}

			$h .= '<div class="util-block-success mb-2">'.$sent.'</div>';

			$rows = '';

			foreach([
				s("1. Le bureau répond") => s("Par e-mail, qu'il accepte votre adhésion ou non."),
				s("2. Vous partagez le contrat") => s("Quand le bureau accepte, vous partagez la souscription de {holder} au contrat {contract}.", [
					'holder' => encode($eSubscription['customer']->getName()),
					'contract' => encode($eSubscription['contract']['name'])
				])
			] as $step => $text) {
				$rows .= '<div class="util-deck-row"><div class="util-deck-row-name">'.$step.'<div class="util-annotation">'.$text.'</div></div></div>';
			}

			$h .= \main\DesignUi::getDeckFold($rows);

		$h .= '</div>';

		return $h;

	}

	public static function getInvitationMail(SubscriptionInvitation $e): array {

		$eSubscription = $e['subscription'];
		$eContract = $eSubscription['contract'];
		$eStructureAmap = $eContract['producer']['amap'];

		$intro = s("Bonjour,");
		$text = s("{holder} vous invite à partager sa souscription au contrat « {contract} » de {producer}, à {amap}. L'invitation vaut jusqu'au {date}.", [
			'holder' => encode($eSubscription['customer']->getName()),
			'contract' => encode($eContract['name']),
			'producer' => encode($eContract['producer']['producer']['name']),
			'amap' => encode($eStructureAmap['name']),
			'date' => ContractWaitingUi::getDay($e['expiresAt'])
		]);
		$url = self::urlAnswerAbsolute($e);

		$rows = \main\MailStructureUi::getText($intro);
		$rows .= \main\MailStructureUi::getText($text);
		$rows .= \main\MailStructureUi::getAction(s("Voir l'invitation"), $url);

		return \main\MailStructureUi::formatRows($eStructureAmap, s("{value} vous invite à partager un contrat", $eSubscription['customer']->getName()), $intro."\n\n".$text."\n\n".$url, $rows);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = SubscriptionInvitation::model()->describer($property, [
			'email' => s("Adresse e-mail de la personne invitée"),
			'pickup' => s("Qui retire les produits"),
			'household' => s("Ménage")
		]);

		switch($property) {

			case 'pickup' :
				$d->values = [
					SubscriptionInvitation::ALTERNATE => s("Chacun une distribution sur deux"),
					SubscriptionInvitation::EITHER => s("L'un ou l'autre, à chaque distribution")
				];
				break;

			case 'household' :
				$d->field = fn(\util\FormUi $form, SubscriptionInvitation $e) => $form->checkbox('household', '1', [
					'checked' => $e['household'],
					'callbackLabel' => fn($input) => $input.' '.s("Cette personne vit avec moi, mon adhésion la couvre")
				]);
				break;

		}

		return $d;

	}

}
?>
