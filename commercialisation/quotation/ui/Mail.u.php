<?php
namespace quotation;

class MailUi {

	/**
	 * L'e-mail mensuel des relevés de prix.
	 *
	 * Il porte deux choses à la fois, et c'est voulu : les prix du moment, qu'on
	 * ouvre parce qu'on en a besoin, et le rappel de confirmer les siens, qu'on
	 * remettrait sinon indéfiniment. Un rappel seul ne s'ouvre pas ; un document
	 * seul ne ramène personne à sa saisie.
	 *
	 * Les prix voyagent en pièce jointe plutôt que dans le corps : c'est un document
	 * qui s'imprime et s'affiche en salle de vente, et un tableau reconstitué en
	 * HTML d'e-mail ne survit pas au passage d'un client de messagerie à l'autre.
	 *
	 * Le lien de désinscription est dans le corps et non dans un pied de page
	 * générique : c'est un envoi récurrent, et la personne qui veut l'arrêter doit
	 * pouvoir le faire là où elle le lit. Il est doublé du réglage de fréquence,
	 * qui répond à « trop souvent » sans faire perdre le document.
	 */
	public function getMonthlyMail(\structure\Structure $eStructure, string $date): array {

		$month = \util\DateUi::getMonthName((int)mb_substr($date, 5, 2)).' '.mb_substr($date, 0, 4);

		$content = '<p>'.s("Bonjour,").'</p>';
		$content .= '<p>'.s("Vous trouverez en pièce jointe le relevé de prix pour toute la France sur le mois de {month}.", ['month' => $month]).'</p>';
		$content .= '<p>'.s("Vous voulez en savoir plus sur votre positionnement et les prix dans votre région ?").'</p>';

		// Le rappel de mettre ses prix à jour vient après le bouton et non avant : on
		// ouvre ce mail pour les prix des autres, pas pour saisir les siens.
		$after = '<p>'.s("Vos prix ont bougé ? Ce sont vos déclarations qui font ces relevés, et elles valent {months} mois. Les mettre à jour prend une minute : vos prix actuels sont déjà préremplis, il suffit de valider ce qui n'a pas bougé.", [
			'months' => QuotationSetting::VALIDITY_MONTHS,
		]).'</p>';
		$after .= '<p>'.s("<link>Mettre à jour mes prix</link>", [
			'link' => \main\MailSoftwareUi::linkTag(\Lime::getUrl().'/ferme/'.$eStructure['id'].'/releves-de-prix'),
		]).'</p>';

		// Le lien de désinscription est dans le corps et non dans un pied générique :
		// c'est un envoi récurrent, et la personne qui veut l'arrêter doit pouvoir le
		// faire là où elle le lit. Il est doublé du réglage de fréquence, qui répond à
		// « trop souvent » sans faire perdre le document.
		$aside = s("Vous pouvez <frequency>choisir une autre fréquence</frequency> ou <unsubscribe>vous désinscrire</unsubscribe>.", [
			'frequency' => \main\MailSoftwareUi::linkTag(\Lime::getUrl().'/ferme/'.$eStructure['id'].'/releves-de-prix'),
			'unsubscribe' => \main\MailSoftwareUi::linkTag(self::getUnsubscribeUrl($eStructure)),
		]);

		return \main\MailSoftwareUi::format(
			s("[{siteName}] Relevés de prix de {month}", ['month' => $month]),
			$content,
			buttonLabel: s("Voir le détail sur {siteName}"),
			buttonUrl: \Lime::getUrl().'/ferme/'.$eStructure['id'].'/releves-de-prix/resultats',
			contentAfter: $after,
			attachment: s("Relevé de prix de {month} en vente directe (France entière)", ['month' => $month]),
			asideTitle: s("Cet e-mail arrive trop souvent ?"),
			asideText: $aside
		);

	}

	/**
	 * L'appel d'un réseau à ses fermes, avec le lien personnel de chacune : la demande, la relance et
	 * l'invitation, que le réseau écrit chacune à sa façon (`$type`).
	 *
	 * Le bouton mène à la page de saisie du réseau, et le lien porte le jeton, ce qui
	 * évite à la ferme d'avoir à se nommer.
	 */
	public function getCommunityInvitationMail(\structure\Structure $eStructureCommunity, Collect $eCollect, string $type, string $url, bool $personal, ?string $subject = NULL, ?string $template = NULL): array {

		[$subjectDefault, $templateDefault] = self::getCustomizeDefault($type);
		$values = self::getValues($type, $eStructureCommunity, $eCollect);

		$title = self::getCustomizedSubject($subject ?? $subjectDefault, $values);

		$content = self::getCustomizedContent($template ?? $templateDefault, $values);

		// Sous le texte du réseau, qui ne sait pas à qui il écrit, seul le lien personnel s'explique :
		// il ouvre la saisie d'une ferme sans compte, et ne doit pas circuler. Une ferme inscrite
		// retrouve ses prix chez elle, et son bouton suffit.
		if($personal) {
			$content .= '<p>'.s("Le bouton ci-dessous ouvre votre formulaire sans avoir à créer de compte. Ce lien vous est personnel, ne le transférez pas.").'</p>';
		}

		return \main\MailSoftwareUi::format(
			$title,
			$content,
			heroTitle: encode($title),
			buttonLabel: s("Renseigner mes prix"),
			buttonUrl: $url,
			footer: FALSE
		);

	}

	/**
	 * Le relevé d'un groupe, envoyé à ses fermes sur sa demande.
	 *
	 * Le document est en pièce jointe, le mot du groupe cité sous le texte du réseau. L'e-mail ne
	 * porte aucun lien : il livre un document, et ne demande rien à la ferme qui le reçoit. Sans
	 * `$withAttachment`, il n'annonce aucune pièce : c'est le test d'un réseau dont aucun relevé ne
	 * peut encore partir (`CommunityMailLib::prepareTestMail()`).
	 */
	public function getCommunityReportMail(\structure\Structure $eStructureCommunity, Collect $eCollect, string $date, ?string $subject = NULL, ?string $template = NULL, bool $withAttachment = TRUE): array {

		[$subjectDefault, $templateDefault] = self::getCustomizeDefault(CommunityMail::CUSTOMIZE_REPORT);
		$values = self::getValues(CommunityMail::CUSTOMIZE_REPORT, $eStructureCommunity, $eCollect, date: $date);

		$title = self::getCustomizedSubject($subject ?? $subjectDefault, $values);

		$content = self::getCustomizedContent($template ?? $templateDefault, $values);

		return \main\MailSoftwareUi::format(
			$title,
			$content,
			heroTitle: encode($title),
			quote: ($eCollect['word'] === NULL) ? NULL : CollectUi::getWordHtml($eCollect['word']),
			attachment: $withAttachment ? s("Relevé de prix du {date}, {name}, tous circuits", ['date' => \util\DateUi::numeric($date), 'name' => encode($eStructureCommunity['name'])]) : NULL,
			footer: FALSE
		);

	}

	/**
	 * La confirmation d'une réponse, envoyée à chaque envoi de la grille d'un réseau.
	 *
	 * Sans compte, ce message est le seul endroit où la personne retrouve son lien de
	 * retour : il nomme le réseau et le nombre de prix enregistrés, et le bouton rouvre
	 * la grille. À zéro, les prix ont été retirés, et le message le dit comme l'écran
	 * « Envoyé » : ce texte-là reste au code, celui du réseau dit un envoi qui compte.
	 * `$personal` dit si `$url` est le lien de retour d'une réponse, le seul qui s'explique.
	 */
	public function getResponseMail(\structure\Structure $eStructureCommunity, Collect $eCollect, int $prices, string $url, bool $personal, ?string $subject = NULL, ?string $template = NULL): array {

		$community = encode($eStructureCommunity['name']);

		[$subjectDefault, $templateDefault] = self::getCustomizeDefault(CommunityMail::CUSTOMIZE_RESPONSE);
		$values = self::getValues(CommunityMail::CUSTOMIZE_RESPONSE, $eStructureCommunity, $eCollect, prices: $prices);

		// Un retrait garde l'objet et le texte du code : ceux du réseau parlent de prix reçus.
		if($prices === 0) {
			$title = self::getCustomizedSubject($subjectDefault, $values);
			$heroTitle = s("Vos prix sont retirés des relevés de {community}", ['community' => $community]);
			$content = '<p>'.s("Bonjour,").'</p>';
			$content .= '<p>'.s("Vos prix ne compteront pas dans le prochain relevé de prix de {community}.", ['community' => $community]).'</p>';
		} else {
			$title = self::getCustomizedSubject($subject ?? $subjectDefault, $values);
			$heroTitle = p("Votre prix est envoyé à {community}", "Vos {value} prix sont envoyés à {community}", $prices, ['community' => $community]);
			$content = self::getCustomizedContent($template ?? $templateDefault, $values);
		}

		if($personal) {
			$content .= '<p>'.s("Le bouton ci-dessous vous ramène sur vos prix pour les modifier. Ce lien vous est personnel, gardez ce message.").'</p>';
		}

		return \main\MailSoftwareUi::format(
			$title,
			$content,
			heroTitle: $heroTitle,
			buttonLabel: s("Modifier mes prix"),
			buttonUrl: $url,
			footer: FALSE
		);

	}

	/**
	 * L'e-mail d'une clé rendu sur l'exemple de `CommunityMailLib::getCustomizeExample()`, le titre et
	 * le texte en cours : celui du panneau de personnalisation, des formulaires d'envoi et de l'onglet
	 * E-mails. Le lien est celui de la collecte, qu'aucune ferme ne possède en propre : c'est l'adresse
	 * que le réseau diffuse, et l'e-mail ne la dit donc pas personnelle, même pour l'invitation et la
	 * confirmation, qui partent chacune avec un lien propre à la ferme qui les reçoit.
	 * `$withAttachment` ne vaut que pour le relevé.
	 */
	public function getCustomizedMail(string $type, Collect $eCollect, ?string $subject = NULL, ?string $template = NULL, bool $withAttachment = TRUE): array {

		$eStructureCommunity = $eCollect['eStructureCommunity'];
		// Un réseau sans collecte n'a pas d'adresse de collecte : l'exemple fabriqué mène à ses relevés.
		$url = $eCollect->exists() ? ResponseUi::urlCollect($eCollect['eCommunity'], $eCollect) : ResponseUi::urlCommunity($eCollect['eCommunity']);

		return match($type) {
			CommunityMail::CUSTOMIZE_REQUEST, CommunityMail::CUSTOMIZE_REMINDER, CommunityMail::CUSTOMIZE_INVITATION => $this->getCommunityInvitationMail($eStructureCommunity, $eCollect, $type, $url, FALSE, $subject, $template),
			CommunityMail::CUSTOMIZE_REPORT => $this->getCommunityReportMail($eStructureCommunity, $eCollect, $eCollect->getValuationDate(), $subject, $template, $withAttachment),
			CommunityMail::CUSTOMIZE_RESPONSE => $this->getResponseMail($eStructureCommunity, $eCollect, self::EXAMPLE_PRICES, $url, FALSE, $subject, $template)
		};

	}

	/**
	 * Le nombre de prix de la confirmation montrée en exemple : plusieurs, pour que le pluriel se lise.
	 */
	const EXAMPLE_PRICES = 12;

	/**
	 * Un e-mail de la mercuriale dans un formulaire d'envoi ou dans l'onglet E-mails : ses gestes, puis
	 * l'e-mail tel qu'il partira, sauf la phrase d'un lien personnel, que seul l'envoi à une ferme
	 * porte (`getCustomizedMail()`). `$eCustomize` est la personnalisation du réseau, vide sans elle.
	 * Dans un panneau, « Réinitialiser » n'est pas proposé : la suppression recharge la page et
	 * fermerait le formulaire, le panneau de personnalisation le porte déjà. `$fold` replie l'aperçu
	 * au téléphone, sur l'onglet qui liste les cinq e-mails (`\mail\CustomizeUi::getMailExample()`).
	 */
	public function getCollectMail(string $type, Collect $eCollect, \mail\Customize $eCustomize, string $title, ?string $info = NULL, bool $withReset = FALSE, bool $fold = FALSE): string {

		$eStructureCommunity = $eCollect['eStructureCommunity'];

		[$mailTitle, , $html] = $this->getCustomizedMail(
			$type,
			$eCollect,
			$eCustomize->empty() ? NULL : $eCustomize['subject'],
			$eCustomize->empty() ? NULL : $eCustomize['template']
		);

		$h = \main\DesignUi::getTitle(
			'h3',
			$title,
			'<div>'.
				'<a href="'.self::getCustomizeUrl($eStructureCommunity, $type, $eCollect).'" class="btn btn-outline-primary">'.\Asset::icon('pencil').' '.s("Personnaliser l'e-mail").'</a>'.
				(($withReset and $eCustomize->notEmpty()) ? ' <a data-ajax="/mail/customize:doDelete" post-id="'.$eCustomize['id'].'" data-confirm="'.s("Revenir sur le titre et le contenu par défaut ?").'" class="btn btn-outline-primary">'.s("Réinitialiser").'</a>' : '').
				' <a data-ajax="/quotation/community:doTestMail" post-id="'.$eStructureCommunity['id'].'" post-type="'.$type.'"'.($eCollect->exists() ? ' post-collect="'.$eCollect['id'].'"' : '').' class="btn btn-outline-primary">'.\Asset::icon('envelope').' '.s("Envoyer un e-mail de test").'</a>'.
			'</div>',
			'mt-2'
		);

		if($info !== NULL) {
			$h .= \main\DesignUi::getCallout('info', $info);
		}

		$h .= new \mail\CustomizeUi()->getMailExample($mailTitle, $html, $fold);

		return $h;

	}

	/**
	 * Le message qu'un réseau écrit aux fermes cochées d'une collecte : son titre et son texte, sans
	 * variable, sans bouton ni lien de saisie. L'aperçu du panneau et l'envoi le rendent tous deux
	 * ici (`CommunityMailLib::sendMessage()`), pour que la ferme lise ce que le réseau a vu.
	 *
	 * Sous le texte du réseau, une phrase dit à la ferme d'où vient l'e-mail et comment répondre :
	 * il part au nom du réseau, qui reçoit les réponses.
	 */
	public function getCommunityMessageMail(\structure\Structure $eStructureCommunity, ?string $subject, string $template): array {

		$title = self::getCustomizedSubject($subject ?? '', []);

		$content = self::getCustomizedContent($template, []);
		$content .= '<p>'.s("Vous recevez cet e-mail parce que votre ferme est membre de {community} ou a répondu à l'un de ses relevés de prix. Pour lui écrire, répondez à cet e-mail.", ['community' => encode($eStructureCommunity['name'])]).'</p>';

		return \main\MailSoftwareUi::format(
			$title,
			$content,
			heroTitle: encode($title),
			footer: FALSE
		);

	}

	/**
	 * L'onglet E-mails des relevés d'un réseau : ses cinq e-mails, sur la collecte d'exemple.
	 *
	 * @param \Collection $cCustomize les personnalisations du réseau, par clé
	 */
	public function getTab(Collect $eCollect, \Collection $cCustomize): string {

		$h = '';

		foreach(CommunityMail::CUSTOMIZE_TYPES as $type) {

			$h .= $this->getCollectMail(
				$type,
				$eCollect,
				$cCustomize->offsetExists($type) ? $cCustomize[$type] : new \mail\Customize(),
				self::getCustomizeTitle($type),
				match($type) {
					CommunityMail::CUSTOMIZE_REQUEST => s("Cet e-mail est envoyé aux fermes de la collecte quand vous leur demandez leurs prix."),
					CommunityMail::CUSTOMIZE_REMINDER => p("Cet e-mail est envoyé aux fermes qui n'ont pas répondu quand vous les relancez, au plus une fois par jour.", "Cet e-mail est envoyé aux fermes qui n'ont pas répondu quand vous les relancez, au plus une fois tous les {value} jours.", QuotationSetting::REMINDER_DELAY),
					CommunityMail::CUSTOMIZE_INVITATION => s("Cet e-mail est envoyé aux adresses que vous donnez dans « Inviter des fermes »."),
					CommunityMail::CUSTOMIZE_REPORT => s("Cet e-mail est envoyé avec le relevé en PDF aux fermes qui ont répondu, quand vous envoyez le relevé."),
					CommunityMail::CUSTOMIZE_RESPONSE => s("Cet e-mail est envoyé à chaque ferme qui envoie ses prix.")
				},
				withReset: TRUE,
				fold: TRUE
			);

		}

		return $h;

	}

	public static function getCustomizeUrl(\structure\Structure $eStructureCommunity, string $type, Collect $eCollect): string {
		return '/mail/customize:create?structure='.$eStructureCommunity['id'].'&type='.$type.($eCollect->exists() ? '&example='.$eCollect['id'] : '');
	}

	public static function getCustomizeTitle(string $type): string {

		return match($type) {
			CommunityMail::CUSTOMIZE_REQUEST => s("La demande de prix"),
			CommunityMail::CUSTOMIZE_REMINDER => s("La relance"),
			CommunityMail::CUSTOMIZE_INVITATION => s("L'invitation"),
			CommunityMail::CUSTOMIZE_REPORT => s("Le relevé"),
			CommunityMail::CUSTOMIZE_RESPONSE => s("La confirmation de réponse")
		};

	}

	/**
	 * Le texte du réseau précède ce que le code garde : le bouton, et pour le relevé le mot joint.
	 */
	public static function getCustomizeLabel(string $type): string {

		return match($type) {
			CommunityMail::CUSTOMIZE_REQUEST, CommunityMail::CUSTOMIZE_REMINDER, CommunityMail::CUSTOMIZE_INVITATION, CommunityMail::CUSTOMIZE_RESPONSE => s("Texte au-dessus du bouton"),
			CommunityMail::CUSTOMIZE_REPORT => s("Texte avant le mot joint")
		};

	}

	public static function getCustomizeVariables(string $type): array {

		$variables = [
			'reseau' => s("Nom du réseau"),
			'collecte' => s("Nom de la collecte"),
		];

		return $variables + match($type) {
			CommunityMail::CUSTOMIZE_REQUEST, CommunityMail::CUSTOMIZE_REMINDER, CommunityMail::CUSTOMIZE_INVITATION => [
				'fin' => s("Date de fin de la collecte")
			],
			CommunityMail::CUSTOMIZE_REPORT => [
				'date' => s("Date du relevé")
			],
			CommunityMail::CUSTOMIZE_RESPONSE => [
				'prix' => s("Les prix reçus, « vos 12 prix »")
			]
		};

	}

	/**
	 * Les valeurs sur l'exemple que la personnalisation montre (`CommunityMailLib::getCustomizeExample()`).
	 */
	public static function getCustomizeValues(string $type, Collect $eCollect): array {
		return self::getValues($type, $eCollect['eStructureCommunity'], $eCollect);
	}

	/**
	 * Les valeurs, encodées pour le HTML. Le relevé porte sa date et la confirmation son nombre de
	 * prix, que la collecte ne dit pas à elle seule.
	 */
	protected static function getValues(string $type, \structure\Structure $eStructureCommunity, Collect $eCollect, ?string $date = NULL, int $prices = self::EXAMPLE_PRICES): array {

		$values = [
			'reseau' => encode($eStructureCommunity['name']),
			// Une collecte d'exemple fabriquée, pour un réseau qui n'en a encore aucune, n'a pas de nom :
			// celui que propose le formulaire de création la remplace.
			'collecte' => ($eCollect['name'] === NULL) ? s("Relevé de printemps") : encode($eCollect['name']),
		];

		return $values + match($type) {
			CommunityMail::CUSTOMIZE_REQUEST, CommunityMail::CUSTOMIZE_REMINDER, CommunityMail::CUSTOMIZE_INVITATION => [
				'fin' => \util\DateUi::numeric($eCollect['endsAt'], \util\DateUi::DATE)
			],
			CommunityMail::CUSTOMIZE_REPORT => [
				'date' => \util\DateUi::numeric($date ?? $eCollect->getValuationDate())
			],
			CommunityMail::CUSTOMIZE_RESPONSE => [
				'prix' => p("votre prix", "vos {value} prix", $prices)
			]
		};

	}

	public static function getCustomizeBlocks(string $type, Collect $eCollect): array {
		return [];
	}

	public static function getCustomizeDefault(string $type): array {

		return match($type) {
			CommunityMail::CUSTOMIZE_REQUEST, CommunityMail::CUSTOMIZE_REMINDER => [
				s("@reseau vous invite à renseigner vos prix"),
				s("Bonjour,

@reseau fait un relevé des prix de vente pratiqués par les fermes. En y participant, vous recevrez ce relevé, qui donne pour chaque produit le prix moyen et la fourchette des prix, pour situer vos propres prix.

Merci de renseigner vos prix jusqu'au @fin.")
			],
			CommunityMail::CUSTOMIZE_INVITATION => [
				s("@reseau vous invite à renseigner vos prix"),
				s("Bonjour,

@reseau fait un relevé des prix de vente pratiqués par les fermes. En y participant, vous recevrez ce relevé, qui donne pour chaque produit le prix moyen et la fourchette des prix, pour situer vos propres prix.")
			],
			CommunityMail::CUSTOMIZE_REPORT => [
				s("Relevé de prix du @date · @reseau"),
				s("Bonjour,

@reseau vous envoie son relevé de prix du @date, calculé sur les prix de ses fermes.")
			],
			CommunityMail::CUSTOMIZE_RESPONSE => [
				s("Vos prix pour @reseau"),
				s("Bonjour,

@reseau a bien reçu @prix pour son prochain relevé de prix.")
			]
		};

	}

	/**
	 * L'objet part en texte : les valeurs, encodées, se décodent après remplacement, et un en-tête de
	 * courriel tient sur une ligne.
	 */
	protected static function getCustomizedSubject(string $subject, array $values): string {

		$title = decode(\main\MailStructureUi::convertTemplate($subject, $values));

		return trim(preg_replace('/\s*\R\s*/u', ' ', $title));

	}

	/**
	 * Le texte du réseau, un paragraphe par bloc séparé d'une ligne vide. `convertTemplate()` encode
	 * le texte avant d'y poser les valeurs, déjà encodées.
	 */
	protected static function getCustomizedContent(string $template, array $values): string {

		$content = '';

		foreach(preg_split('/\R\s*\R/u', trim(\main\MailStructureUi::convertTemplate($template, $values))) as $paragraph) {

			if($paragraph !== '') {
				$content .= '<p>'.preg_replace('/\R/u', '<br/>', $paragraph).'</p>';
			}

		}

		return $content;

	}

	/**
	 * Le lien de désinscription.
	 *
	 * L'empreinte de la structure authentifie le lien, comme pour l'opt-in des
	 * campagnes : sans elle, une désinscription se déclencherait en incrémentant un
	 * nombre dans l'URL.
	 */
	public static function getUnsubscribeUrl(\structure\Structure $eStructure): string {
		return \Lime::getUrl().'/releves-de-prix/rappel/'.$eStructure['id'].'/'.$eStructure->getChecksum();
	}

	public function getUnsubscribe(\structure\Structure $eStructure, string $checksum): string {

		$form = new \util\FormUi();

		$h = $form->openAjax('/quotation/suggestion:doUnsubscribe');

			$h .= $form->hidden('structure', $eStructure);
			$h .= $form->hidden('checksum', $checksum);

			$h .= '<p>'.s("{value} reçoit les prix du moment par e-mail.", '<b>'.encode($eStructure['name']).'</b>').'</p>';

			$h .= $form->submit(s("Ne plus recevoir cet e-mail"));

		$h .= $form->close();

		return $h;

	}

	public function unsubscribed(\structure\Structure $eStructure): string {

		$h = '<div class="util-block-info">';
			$h .= '<h2>'.s("C'est fait").'</h2>';
			$h .= '<p>'.s("Vous ne recevrez plus les prix du moment par e-mail. Vos prix déjà déclarés restent publiés jusqu'à leur échéance.").'</p>';
			$h .= '<p>'.s("Vous pouvez réactiver cet envoi à tout moment depuis les réglages des relevés de prix.").'</p>';
		$h .= '</div>';

		return $h;

	}

}
?>
