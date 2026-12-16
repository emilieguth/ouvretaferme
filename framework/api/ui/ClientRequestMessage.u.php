<?php
namespace api;

class ClientRequestMessageUi {

	public static function getThreadId(ClientRequest $eClientRequest): string {
		return 'api-request-thread-'.$eClientRequest['id'];
	}

	/**
	 * Le titre, le compteur du non-lu, le fil et la saisie, en un seul nœud : c'est lui que remplace la réponse
	 * à un envoi. Seule l'équipe voit qui a écrit et a le lien vers son compte : le demandeur lit un message
	 * de l'équipe signé par l'équipe. `$heading` suit le rang des sections de la page.
	 *
	 * Tant que l'équipe n'a pas écrit, le demandeur n'a rien à quoi répondre : sa saisie reste fermée derrière
	 * « Écrire à l'équipe », comme sur une demande d'aide à la comptabilité. Une demande décidée n'a plus de saisie,
	 * d'aucun côté (`ClientRequestMessage::acceptCreate()`), et son fil sans message ne s'affiche pas.
	 */
	public function getThread(ClientRequest $eClientRequest, \Collection $cClientRequestMessage, int $unread, string $side, string $heading = 'h3'): string {

		$eClientRequest->expects(['teamSentAt', 'status']);

		$writable = new ClientRequestMessage(['request' => $eClientRequest])->acceptCreate();

		if($writable === FALSE and $cClientRequestMessage->empty()) {
			return '';
		}

		$open = (
			$side === ClientRequestMessage::TEAM or
			$eClientRequest['teamSentAt'] !== NULL
		);

		$actions = '';

		if($writable and $open === FALSE) {
			\Asset::js('api', 'request.js');
			$actions = '<div><a onclick="ApiRequest.toggleMessage(this)" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Écrire à l'équipe").'</a></div>';
		}

		$h = '<div id="'.self::getThreadId($eClientRequest).'">';

			$h .= \main\DesignUi::getTitle($heading, s("Échanges").($unread > 0 ? ' '.\main\DesignUi::getCounter($unread) : ''), $actions, 'mt-2');

			if($cClientRequestMessage->notEmpty()) {
				$h .= $this->getMessages($cClientRequestMessage, $side);
			}

			if($writable) {
				$h .= '<div class="util-block mt-1'.($open ? '' : ' hide').'" data-api-request-message>';
					$h .= $this->create($eClientRequest, $side);
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	private function getMessages(\Collection $cClientRequestMessage, string $side): string {

		$rows = '';

		foreach($cClientRequestMessage as $eClientRequestMessage) {

			$eUserAuthor = $eClientRequestMessage['user'];
			$team = ($eClientRequestMessage['side'] === ClientRequestMessage::TEAM);

			$rows .= '<div class="util-deck-row util-deck-row-top'.($eClientRequestMessage['unread'] ? ' util-deck-row-unread' : '').'">';

				if($team and $side === ClientRequestMessage::REQUESTER) {
					$rows .= '<span class="util-icon util-icon-round util-icon-brand">'.\Asset::svg('main', 'svg/logo-otf.svg').'</span>';
				} else {
					$rows .= \user\UserUi::getVignette($eUserAuthor, '1.75rem');
				}

				$rows .= '<div class="util-deck-row-name">';

					if($side === ClientRequestMessage::TEAM) {
						$rows .= '<b><a href="/user/admin/?id='.$eUserAuthor['id'].'">'.\user\UserUi::name($eUserAuthor).'</a></b>';
						if($team) {
							$rows .= ' <span class="badge badge-outline">'.s("Équipe Ouvretaferme").'</span>';
						}
					} else if($team) {
						$rows .= '<b>'.s("L'équipe de Ouvretaferme").'</b>';
					} else {
						$rows .= '<b>'.\user\UserUi::name($eUserAuthor).'</b>';
					}

					$rows .= '<p>'.\util\TextUi::multiline($eClientRequestMessage['content']).'</p>';

				$rows .= '</div>';

				$rows .= '<div class="util-thread-side">';
					$rows .= '<span class="util-annotation">'.\util\DateUi::numeric($eClientRequestMessage['createdAt'], \util\DateUi::DAY_MONTH).'</span>';
				$rows .= '</div>';

			$rows .= '</div>';

		}

		$h = '<div class="util-cards util-cards-1 util-thread">';
			$h .= \main\DesignUi::getDeckFold($rows);
		$h .= '</div>';

		return $h;

	}

	public function create(ClientRequest $eClientRequest, string $side): string {

		$form = new \util\FormUi(['columns' => 1]);

		$action = match($side) {
			ClientRequestMessage::TEAM => '/api/admin/request:doCreateMessage',
			ClientRequestMessage::REQUESTER => '/api/request:doCreateMessage',
		};

		$h = $form->openAjax($action, ['id' => self::getThreadId($eClientRequest).'-form']);

			$h .= $form->hidden('request', $eClientRequest);

			$h .= $form->dynamicGroup(new ClientRequestMessage(['content' => NULL]), 'content', function(\PropertyDescriber $d) use($side) {
				$d->label = match($side) {
					ClientRequestMessage::TEAM => s("Votre message au demandeur"),
					ClientRequestMessage::REQUESTER => s("Votre message à l'équipe"),
				};
			});

			$h .= $form->group(content: $form->submit(s("Envoyer")));

		$h .= $form->close();

		return $h;

	}

	/**
	 * L'e-mail au demandeur ne nomme pas l'auteur : c'est l'équipe qui écrit.
	 */
	public function getRequesterMail(ClientRequest $eClientRequest, ClientRequestMessage $eClientRequestMessage): array {

		$eClientRequest->expects(['appName', 'status', 'createdAt']);

		return [
			'title' => s("L'équipe de Ouvretaferme vous a écrit sur votre demande d'accès à l'API"),
			'heroTitle' => s("Un message sur votre demande"),
			'content' => '<p>'.s("Bonjour,").'</p>'.
				'<p>'.s("L'équipe de Ouvretaferme a écrit sur votre demande d'accès à l'API pour {app}.", ['app' => '<b>'.encode($eClientRequest['appName']).'</b>']).'</p>',
			'facts' => [
				s("Demandée le") => \util\DateUi::numeric($eClientRequest['createdAt'], \util\DateUi::DATE),
				s("État") => ClientRequestUi::getStatusLabel($eClientRequest),
			],
			'quote' => \util\TextUi::multiline($eClientRequestMessage['content']),
			'buttonLabel' => s("Répondre sur Ouvretaferme"),
			'buttonUrl' => \Lime::getUrl().ClientRequestUi::url($eClientRequest),
		];

	}

	public function getTeamMail(ClientRequest $eClientRequest, ClientRequestMessage $eClientRequestMessage): array {

		$eClientRequest->expects(['id', 'appName', 'status', 'organization', 'user' => ['firstName', 'lastName', 'email']]);

		$requester = \user\UserUi::name($eClientRequest['user']);

		if($eClientRequest['organization'] !== NULL) {
			$requester .= ', '.encode($eClientRequest['organization']);
		}

		return [
			// L'objet est du texte, pas du HTML : les noms y passent tels quels, comme dans `ClientRequestUi::getTeamMail()`.
			'title' => s("Message de {user} sur sa demande d'accès à l'API pour {app}", [
				'user' => ($eClientRequest['user']['firstName'] === NULL) ? $eClientRequest['user']['lastName'] : $eClientRequest['user']['firstName'].' '.$eClientRequest['user']['lastName'],
				'app' => $eClientRequest['appName'],
			]),
			'content' => '<p>'.s("Le demandeur a écrit sur sa demande d'accès à l'API.").'</p>',
			'facts' => [
				s("Application") => encode($eClientRequest['appName']),
				s("Écrit par") => $requester,
				s("Adresse e-mail") => encode($eClientRequest['user']['email']),
				s("État de la demande") => ClientRequestUi::getStatusLabel($eClientRequest),
			],
			'quote' => \util\TextUi::multiline($eClientRequestMessage['content']),
			'buttonLabel' => s("Voir la demande"),
			'buttonUrl' => \Lime::getUrl().'/api/admin/request/'.$eClientRequest['id'],
			'footer' => FALSE,
		];

	}

	public static function p(string $property): \PropertyDescriber {

		$d = ClientRequestMessage::model()->describer($property, [
			'content' => s("Message"),
		]);

		switch($property) {

			case 'content' :
				$d->field = 'textarea';
				$d->attributes = ['rows' => 3];
				break;

		}

		return $d;

	}

}
?>
