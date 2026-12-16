<?php
namespace quotation;

/**
 * La page de saisie d'un réseau : trois étapes, sans compte, sous le bandeau du réseau.
 *
 * Elle hérite du tunnel public plutôt que de le recopier. Les crochets de
 * `ContributeUi` suffisent à la distinguer — ses étapes, ses routes, ses champs
 * cachés, ses deux encarts —, et la grille des prix et ses garde-fous restent écrits
 * une seule fois. Deux tunnels qui rendent la même grille ne peuvent pas diverger
 * tant qu'ils la partagent.
 *
 * Trois différences avec le tunnel public, et elles viennent toutes du contrat : il
 * n'y a pas d'étape de filières (le réseau sait ce qu'il demande), la dernière étape
 * propose un compte au lieu de l'exiger, et la page porte le bandeau du réseau.
 */
class ResponseUi extends ContributeUi {

	public function __construct(
		private \structure\Structure $eStructureCommunity = new \structure\Structure(),
		private string $invitationToken = '',
		private Response $eResponse = new Response(),
		private \structure\Community $eCommunity = new \structure\Community(),
		private Response $eResponseForm = new Response(),
		private bool $isLogged = FALSE,
		private Collect $eCollect = new Collect(),
		private Collect $eCollectLink = new Collect(),
		private \structure\Structure $eStructureProducer = new \structure\Structure()
	) {

		parent::__construct();

		\Asset::css('main', 'template-community.css');
		\Asset::css('quotation', 'response.css');
		\Asset::js('quotation', 'response.js');

	}

	/**
	 * Des adresses absolues : la page vit sur le domaine des réseaux, et ces liens partent dans des
	 * e-mails, dans le presse-papiers depuis `www` et dans le retour de connexion, qu'une adresse
	 * relative ramènerait sur `www` (`ConnectionLib::getDefaultRedirect()`).
	 */
	public static function urlCommunity(\structure\Community $eCommunity): string {
		return \structure\CommunityUi::url($eCommunity).'/releves-de-prix';
	}

	/**
	 * L'adresse publique d'une collecte, celle que le réseau diffuse et que portent ses e-mails.
	 */
	public static function urlCollect(\structure\Community $eCommunity, Collect $eCollect): string {
		return self::urlCommunity($eCommunity).'/'.$eCollect['hash'];
	}

	public static function urlInvitation(\structure\Community $eCommunity, string $token): string {
		return self::urlCommunity($eCommunity).'/invitation/'.$token;
	}

	public static function urlResponse(\structure\Community $eCommunity, string $token): string {
		return self::urlCommunity($eCommunity).'/reponse/'.$token;
	}

	/**
	 * L'URL d'une étape, sur le lien par lequel on est entré.
	 *
	 * Le jeton reste dans le chemin d'une étape à l'autre : sans lui, revenir en arrière
	 * ferait perdre la réponse qu'on est en train de compléter. La collecte suit, dans le chemin
	 * sur son propre lien et en paramètre sur un lien personnel, dont la forme ne change pas :
	 * c'est elle qui dit quelle grille la page rend. Sans collecte, l'étape retombe sur l'adresse
	 * du réseau, qui dit qu'aucun relevé n'est en cours : un retour arrière après la clôture y mène.
	 */
	public static function urlStep(\structure\Community $eCommunity, string $invitationToken, string $responseToken, string $step, Collect $eCollect): string {

		if($invitationToken !== '') {
			return self::withCollect(self::urlInvitation($eCommunity, $invitationToken).'?step='.$step, $eCollect);
		}

		if($responseToken !== '') {
			return self::withCollect(self::urlResponse($eCommunity, $responseToken).'?step='.$step, $eCollect);
		}

		if($eCollect->empty()) {
			return self::urlCommunity($eCommunity).'?step='.$step;
		}

		return self::urlCollect($eCommunity, $eCollect).'?step='.$step;

	}

	/**
	 * La collecte posée en paramètre sur un lien personnel, qui ne la porte pas dans son chemin.
	 *
	 * Une réponse garde son lien après la fin de sa collecte, pour relire l'écran « Envoyé » : il
	 * n'a alors plus de collecte à nommer.
	 */
	public static function withCollect(string $url, Collect $eCollect): string {

		if($eCollect->empty()) {
			return $url;
		}

		return $url.(str_contains($url, '?') ? '&' : '?').'collect='.$eCollect['hash'];

	}

	/**
	 * Trois étapes et non quatre. La filière ne se demande pas : un réseau propose ses
	 * cotations, pas un catalogue à trier. Et « Votre compte » devient « Envoyé »,
	 * parce que les prix sont enregistrés avant qu'on parle de compte.
	 */
	protected function getStepList(): array {

		return [
			'prices' => s("Vos prix"),
			'structure' => s("Votre ferme"),
			'done' => s("Envoyé"),
		];

	}

	/**
	 * Les liens d'étape portent la collecte du lien, même terminée, que `$eCollectLink` reçoit de la
	 * page : `$eCollect`, celle dont l'écran rend la grille, est vide après la clôture.
	 */
	protected function getStepUrl(string $step): string {
		return self::urlStep($this->eCommunity, $this->invitationToken, $this->getResponseToken(), $step, $this->eCollectLink);
	}

	private function getResponseToken(): string {
		return $this->eResponse->notEmpty() ? $this->eResponse['token'] : '';
	}

	protected function getAction(string $action): string {
		return self::urlCommunity($this->eCommunity).':'.$action;
	}

	/**
	 * Le jeton voyage avec les prix, à la place des filières du tunnel public : l'adresse de
	 * l'action nomme le réseau, le jeton dit pour quelle réponse on écrit, et une page publique
	 * n'a pas de session à interroger.
	 *
	 * La collecte voyage avec lui, et pour une raison plus dure : elle borne la grille, et
	 * `ResponseLib::updatePrices()` ferme tout prix que la grille qu'elle reçoit ne porte pas.
	 * Une grille bornée à l'affichage et entière à l'écriture effacerait donc les prix des
	 * filières que la ferme n'a pas vues.
	 *
	 * La grille d'une ferme rattachée nomme la ferme, que l'écriture confronte à celle qu'elle résout.
	 */
	protected function getPricesHidden(\util\FormUi $form, array $sectors): string {

		$h = $this->getTokenHidden($form).$this->getCollectHidden($form);

		if($this->eStructureProducer->notEmpty()) {
			$h .= $form->hidden('structure', $this->eStructureProducer);
		}

		return $h;

	}

	/**
	 * Les mêmes à l'étape 2, et pour les mêmes raisons : sans le jeton, une réponse arrivée par
	 * un lien personnel perdrait son invitation ; sans la collecte, c'est l'étape qui écrit
	 * enfin les prix rangés par la précédente qui repartirait sur une autre grille, et
	 * n'écrirait rien de ce qui a été saisi.
	 */
	protected function getStructureHidden(\util\FormUi $form): string {
		return $this->getTokenHidden($form).$this->getCollectHidden($form);
	}

	/**
	 * La collecte dont le formulaire a rendu la grille : l'écriture ne connait qu'elle
	 * (`CollectLib::getForWrite()`), et un envoi qui ne la nomme pas est refusé.
	 */
	private function getCollectHidden(\util\FormUi $form): string {
		return $form->hidden('collect', $this->eCollect['hash']);
	}

	private function getTokenHidden(\util\FormUi $form): string {

		$h = '';

		// Le nom du champ dit de quel jeton il s'agit : la page ne les distingue pas
		// autrement, et deux jetons de trente caractères se ressemblent trait pour trait.
		if($this->invitationToken !== '') {
			$h .= $form->hidden('invitation', $this->invitationToken);
		} else if($this->eResponse->notEmpty()) {
			$h .= $form->hidden('response', $this->eResponse['token']);
		}

		return $h;

	}

	/**
	 * Le raccourci du compte, réécrit : sur la page d'un réseau, se connecter ne fait
	 * pas saisir depuis sa ferme. La réponse reste celle du réseau, et le compte ne
	 * donne que son adresse à l'étape suivante.
	 *
	 * La connexion ramène sur la grille du lien par lequel on est entré, par `redirect`
	 * que `ConnectionLib::getDefaultRedirect()` lit après `log:in`. Les prix déjà tapés
	 * attendent en session : `ConnectionLib::doLogIn()` ne la vide que si une session
	 * utilisateur existait, ce que `Response` surveille.
	 *
	 * `btn-outline-muted` : son encre et sa bordure ne lisent pas `--primary`, ce qui le
	 * distingue du bouton principal de l'étape.
	 */
	protected function getAccountNotice(): string {

		$h = '<p>'.s("Connectez-vous et vous reviendrez sur cette page avec les prix déjà saisis. L'adresse e-mail de votre compte sera reprise à l'étape suivante.").'</p>';
		$h .= '<a href="/user/log:form?redirect='.urlencode($this->getStepUrl('prices')).'" class="btn btn-outline-muted">'.s("Se connecter").'</a>';

		return \main\DesignUi::getAccentCard('info', NULL, s("Vous avez déjà un compte ?"), $h, 'quotation-contribute-notice');

	}

	/**
	 * Une réponse connue arrive par un lien qui la nomme, et n'a plus qu'une étape à
	 * franchir : ni fil d'étapes, ni raccourci du compte. Une réponse neuve lit le mode
	 * d'emploi du réseau sous le fil et au-dessus du titre, et le raccourci du compte
	 * seulement si personne n'est connecté.
	 *
	 * L'encadré ne porte que des faits, jamais le geste à faire : une grille pré-remplie
	 * avec un bouton au bout se comprend sans qu'on dise de corriger puis de confirmer.
	 * La date est celle de la dernière saisie, chaque confirmation rouvrant tous les prix
	 * de la grille ce jour-là.
	 */
	protected function getPricesIntro(array $prices, array $reachable): string {

		// Une ferme rattachée n'a qu'une étape, comme une réponse connue : la grille est la sienne,
		// et le mode d'emploi du réseau reste au-dessus, qu'elle n'a peut-être jamais lu.
		if($this->eResponse->notEmpty() or $this->eStructureProducer->notEmpty()) {

			$h = $this->eStructureProducer->notEmpty() ? $this->getHelp() : '';

			$h .= '<div class="util-title mb-2">';
				$h .= '<h1 class="mb-0">'.s("Vos prix, {value}", encode($this->eStructureProducer->notEmpty() ? $this->eStructureProducer['name'] : $this->eResponse['name'])).'</h1>';
				if($this->eResponse->notEmpty()) {
					$h .= \main\DesignUi::getActionBar($this->getRestart('btn btn-outline-primary'));
				}
			$h .= '</div>';

			$facts = [];

			if($prices !== [] and $this->eStructureProducer->notEmpty()) {
				$facts[] = s("Les prix en cours de votre ferme sont repris ci-dessous.");
			} else if($prices !== []) {
				$facts[] = s("Vos prix du {date} sont repris ci-dessous.", ['date' => \util\DateUi::numeric($this->eResponse['updatedAt'], \util\DateUi::DATE)]);
			}

			$facts[] = s("Ce que vous confirmez entre dans la collecte de {community}, qui se clôt le {date}.", ['community' => encode($this->eStructureCommunity['name']), 'date' => \util\DateUi::numeric($this->eCollect['endsAt'], \util\DateUi::DATE)]);

			$h .= '<div class="util-block-info mb-3">'.implode('<br/>', $facts).'</div>';

			return $h;

		}

		$h = '';
		$h .= $this->getHelp();
		$h .= $this->getSteps('prices', $reachable);
		$h .= $this->getHeader(s("Vos prix de vente"), s("Laissez vide ce que vous ne vendez pas."));

		if($this->isLogged === FALSE) {
			$h .= $this->getAccountNotice();
		}

		return $h;

	}

	/**
	 * Le réseau ne lit pas les données régionales de la mercuriale générale : l'étape ne
	 * parle que de ce qui est envoyé.
	 */
	protected function getStructureSubtitle(int $prices): string {
		return p("Votre prix est prêt à être envoyé.", "Vos {value} prix sont prêts à être envoyés.", $prices);
	}

	protected function getPostcodeHelp(): string {
		return s("{value} n'en voit que votre département.", encode($this->eStructureCommunity['name']));
	}

	protected function isPostcodeRequired(): bool {
		return TRUE;
	}

	/**
	 * Un réseau connaît ses fermes : sa page ne leur demande pas de SIRET.
	 */
	protected function hasSiret(): bool {
		return FALSE;
	}

	/**
	 * L'adresse qui reçoit le lien de modification à chaque envoi. Elle vient d'une réponse
	 * et non de la ferme du formulaire : c'est une colonne de `quotation\Response`.
	 */
	protected function getStructureEmail(\util\FormUi $form): string {

		return $form->dynamicGroup($this->eResponseForm, 'email*', function(\PropertyDescriber $d) {
			$d->after = \util\FormUi::info(s("{value} voit cette adresse, qui reçoit le lien pour modifier vos prix.", encode($this->eStructureCommunity['name'])));
		});

	}

	/**
	 * Le consentement que le compte donne dans le tunnel public, et qui ne parle ici que
	 * du réseau : une réponse sans compte n'entre pas dans la mercuriale générale. Le
	 * bouton dit ce qu'il fait, ce formulaire enregistre la réponse.
	 */
	protected function getStructureSubmit(\util\FormUi $form): string {

		$label = s("J'accepte que mes prix entrent, agrégés, dans les relevés de prix de {value}", encode($this->eStructureCommunity['name']));

		$h = $form->group(
			content: $form->checkbox('consent', 1, ['callbackLabel' => fn($input) => $input.' '.$label])
		);

		$h .= '<div class="quotation-contribute-buttons">';
			$h .= $form->submit(s("Envoyer mes prix"), ['class' => 'btn btn-primary btn-xl']);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le second paragraphe du tunnel public parle du compte, et il serait faux ici : ce
	 * qui est saisi appartient au réseau et non à une ferme qui n'existe pas encore.
	 */
	protected function getStructureInfo(): string {

		$content = '<p>'.s("Ces informations restent dans les relevés de prix de {value} et ne sont jamais publiées. Le code postal situe votre ferme par son département, l'adresse e-mail reçoit le lien pour modifier vos prix.", encode($this->eStructureCommunity['name'])).'</p>';

		return \main\DesignUi::getAccentCard('info', NULL, s("Pourquoi ces informations ?"), $content);

	}

	/**
	 * Une réponse connue ne franchit plus qu'une étape : elle confirme, et c'est fini, comme une
	 * ferme rattachée. Une réponse neuve continue vers son identité.
	 */
	protected function getPricesLabel(): string {
		return ($this->eResponse->notEmpty() or $this->eStructureProducer->notEmpty()) ? s("Confirmer mes prix") : s("Continuer");
	}

	/**
	 * Le geste qui rend la page à quelqu'un d'autre : une ferme qui n'est pas celle que
	 * l'écran nomme, ou la même sur un poste partagé.
	 *
	 * Il ramène sur le lien de la collecte, et `origin=restart` dit au navigateur d'y
	 * oublier le jeton qu'il retenait. C'est le serveur qui commande cet oubli, et non un
	 * écouteur posé sur le lien : un délégué de clic passerait avant ou après celui de la
	 * navigation ajax selon l'ordre où les deux fichiers ont été chargés.
	 */
	private function getRestart(string $class): string {
		return '<a href="'.self::urlCollect($this->eCommunity, $this->eCollect).'?origin=restart" class="'.$class.'">'.s("Recommencer de zéro").'</a>';
	}

	/**
	 * Le bandeau du réseau, celui de ses propres écrans, dans sa variante sans onglets
	 * (`is-public`, `template-community.css`) : le logo, le nom et ce que la page recueille
	 * (banc 3A de la planche).
	 *
	 * Sans logo, le nom reprend le bord : `StructureUi::getRealLogo()` rendrait un carré vide
	 * de la taille du logo, et le nom glisserait sans rien devant.
	 */
	public function getBanner(): string {

		$h = '<div class="community-header is-public"'.\structure\StructureUi::getCommunityColorStyle($this->eStructureCommunity).'>';

			$h .= '<div class="container">';

				$title = '<div>';
					$title .= '<h1>'.encode($this->eStructureCommunity['name']).'</h1>';
					$title .= '<div>'.s("Relevés de prix des fermes du réseau").'</div>';
				$title .= '</div>';

				if($this->eStructureCommunity['logo'] === NULL) {
					$h .= $title;
				} else {
					$h .= \main\DesignUi::getVignette('div', \structure\StructureUi::getRealLogo($this->eStructureCommunity, '4rem'), $title);
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'accès aux relevés sur la page d'un réseau qui propose aussi des formations
	 * (`structure/communityAddress.p.php`) : le contenu d'abord, la saisie des prix ensuite.
	 *
	 * Rien sans collecte ouverte au public : le bouton mènerait à une page qui ne demande rien.
	 */
	public static function getCommunityAccess(\structure\Community $eCommunity, Collect $eCollect): string {

		if($eCollect->empty()) {
			return '';
		}

		$h = \main\DesignUi::getTitle('h2', s("Relevés de prix"), class: 'mt-2');

		$h .= '<div class="util-cards util-cards-2">';
			$h .= '<a href="'.self::urlCollect($eCommunity, $eCollect).'" class="util-deck">';
				$h .= \main\DesignUi::getDeckHeadVisual('', s("Donner vos prix de vente"), s("Ils comptent dans le relevé en cours du réseau."), 'chevron-right');
			$h .= '</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le nœud que lit la mémoire d'appareil (`response.js`), et rien d'autre : le JS
	 * n'interprète jamais l'adresse, c'est le serveur qui dit ce qu'il y a à faire.
	 *
	 * Trois ordres, un seul à la fois. Sur une réponse résolue, retenir son jeton — ce qui
	 * vaut pour le lien personnel d'une invitation comme pour le lien de retour, et repousse
	 * l'oubli d'un an à chaque passage. Sur le lien de la collecte, ramener sur la réponse retenue
	 * s'il y en a une, le gabarit portant la place du jeton. Sur « Recommencer de zéro »,
	 * oublier.
	 *
	 * ⚠️ Un lien personnel encore sans réponse ne donne aucun ordre. Il nomme déjà quelqu'un,
	 * et une mémoire d'appareil qui l'emporterait sur lui enverrait la ferme invitée sur la
	 * réponse d'une autre : deux fermes d'un même réseau partagent parfois un poste.
	 */
	public function getMemory(bool $forget): string {

		if($forget) {
			$order = ' data-forget="1"';
		} else if($this->eResponse->notEmpty()) {
			$order = ' data-token="'.encode($this->eResponse['token']).'"';
		} else if($this->invitationToken === '') {
			$order = ' data-recognize="'.encode(self::withCollect(self::urlResponse($this->eCommunity, '__token__').'?origin=device', $this->eCollect)).'"';
		} else {
			return '';
		}

		return '<div id="quotation-response-memory" class="hide" data-community="'.$this->eStructureCommunity['id'].'"'.$order.'></div>';

	}

	/**
	 * Ce que rend la page quand aucune collecte ouverte ne demande de prix : le lien nomme une
	 * collecte terminée, ou le réseau n'en tient aucune qui vise celui qui arrive.
	 *
	 * Le premier texte est écrit depuis ce que le producteur sait, et non depuis le vocabulaire
	 * du réseau : il a reçu un lien et on lui demandait ses prix, « collecte » est le mot que le
	 * réseau emploie pour organiser sa demande, pas celui qu'il a lu. Le nom de la collecte n'y
	 * parait pas, arbitré le 01/10/2026.
	 */
	public function getNoCollect(bool $closed): string {

		return \main\DesignUi::getBlockEmpty($closed ?
			s("Le relevé auquel ce lien vous invitait est terminé") :
			s("{value} ne relève pas de prix en ce moment", encode($this->eStructureCommunity['name']))
		);

	}

	/**
	 * Le mot d'accueil du formulaire : celui de la collecte qui appelle, sinon celui que le
	 * réseau a écrit une fois pour toutes.
	 *
	 * Jamais les deux : une collecte qui se donne la peine d'écrire à ses fermes dit ce
	 * qu'elle attend d'elles, et le mot du réseau redirait la même chose à côté. Rien du tout
	 * si aucun des deux n'existe, un encart vide au-dessus de la grille disant qu'il manque
	 * quelque chose.
	 *
	 * La description d'une collecte est un texte simple, saisi dans le panneau d'ouverture, là
	 * où le mot du réseau porte le XML de l'éditeur.
	 */
	private function getHelp(): string {

		// Le corps est un texte libre du réseau, sans titre ni mascotte.
		if($this->eCollect['description'] !== NULL) {
			return \main\DesignUi::getWelcome('', \util\TextUi::multiline($this->eCollect['description']), '', class: 'mb-3');
		}

		// `->empty()` d'abord : sur un groupe sans ligne `Community`, lire la propriété rend NULL
		// **avec un warning**, qui suffit à casser le JSON d'une réponse ajax en dev.
		if($this->eCommunity->empty() or $this->eCommunity['quotationHelp'] === NULL) {
			return '';
		}

		return \main\DesignUi::getWelcome('', new \editor\EditorUi()->value($this->eCommunity['quotationHelp']), '', class: 'mb-3');

	}

	/**
	 * Ce que voit une ferme que son navigateur a reconnue : qui elle est, ce qu'elle a
	 * déjà déclaré, et le choix entre reprendre et repartir.
	 *
	 * On le lui demande plutôt que de rouvrir sa grille directement : un jeton retenu par
	 * un navigateur n'est pas une connexion, et un poste partagé doit pouvoir démentir
	 * avant que l'écran ne montre des prix.
	 *
	 * Le nom et le compte de prix viennent du serveur, qui a résolu le jeton : le JS n'a
	 * fait que ramener ici, il ne lit rien de la réponse.
	 */
	public function getRecognized(int $prices): string {

		$date = \util\DateUi::numeric($this->eResponse['updatedAt'], \util\DateUi::DATE);

		$h = $this->getHeader(
			s("Vous avez déjà répondu"),
			s("Cet appareil a répondu pour <b>{value}</b> le {date}.", ['value' => encode($this->eResponse['name']), 'date' => $date])
		);

		$h .= \main\DesignUi::getFiguresLine([
			\main\DesignUi::getFiguresLineItem(encode($this->eResponse['name']), s("Ferme")),
			\main\DesignUi::getFiguresLineItem((string)$prices, s("Prix déjà déclarés"))
		], 'mb-2');

		// Une réponse sans prix n'a rien à reprendre, et l'inviter à le faire ne voudrait
		// rien dire. Le fait se dit sans nommer qui a vidé la grille : la ferme peut
		// s'être retirée elle-même, le réseau peut l'avoir retirée (`ResponseLib::delete()`).
		if($prices === 0) {
			$title = s("Renseigner vos prix");
			$text = s("Vous n'avez aucun prix en cours dans les relevés de {value}.", encode($this->eStructureCommunity['name']));
		} else {
			$title = s("Reprendre vos prix du {date}", ['date' => $date]);
			$text = s("Vos prix sont repris tels que vous les aviez laissés.");
		}

		$buttons = '<a href="'.self::withCollect(self::urlResponse($this->eCommunity, $this->eResponse['token']), $this->eCollect).'" class="btn btn-primary">'.(($prices === 0) ? s("Renseigner mes prix") : s("Reprendre mes prix")).'</a>';
		$buttons .= $this->getRestart('btn btn-outline-primary');

		$h .= \main\DesignUi::getBlockEmpty($title, $text, $buttons, cta: TRUE);

		return $h;

	}

	public function getJoin(\Collection $cStructureJoin): string {

		$network = encode($this->eStructureCommunity['name']);

		if($cStructureJoin->count() === 1) {
			$line = s("Votre ferme {farm} rejoindra le réseau {network}.", ['farm' => encode($cStructureJoin->first()['name']), 'network' => $network]);
		} else {
			$line = s("Vous choisirez la ferme qui rejoindra le réseau {network}.", ['network' => $network]);
		}

		$gesture = '<div class="color-muted">'.$line.'</div>';
		$gesture .= '<a data-ajax="'.$this->getAction('doJoin').'" post-collect="'.$this->eCollect['hash'].'" class="btn btn-primary btn-lg">'.s("Rejoindre et répondre").'</a>';
		$gesture .= '<a href="'.$this->getStepUrl('prices').'&rejoindre=non" class="btn btn-outline-primary btn-lg">'.s("Répondre sans rejoindre").'</a>';

		$h = '<div class="quotation-contribute-narrow">';
			$h .= \structure\InviteUi::getCard($this->eStructureCommunity, $network, s("Rejoignez {value} avant de répondre", $network), [], $gesture);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Étape 3 : c'est enregistré, et le compte se propose sans s'imposer.
	 *
	 * L'inscription est celle de `/inscription/producteur`, comme à la dernière étape du
	 * tunnel public, et elle ne promet rien des prix : un compte ne reprend pas une
	 * réponse, qui appartient au réseau. `$eUser` est vide pour qui est déjà connecté.
	 *
	 * Le fil d'étapes ne se rend qu'au bout du tunnel de l'étape 2 (`$fromStructure`) : une
	 * réponse confirmée par son lien n'a franchi qu'une étape, et n'a pas de fil. Seule
	 * « Vos prix » y est un lien, l'identité ne se redemandant pas à une réponse existante.
	 */
	public function getSent(int $prices, bool $fromStructure, \user\User $eUser, \structure\Invite $eInvite): string {

		$h = $fromStructure ? $this->getSteps('done', ['prices']) : '';

		$h .= '<div class="quotation-contribute-narrow">';

			if($prices === 0) {
				$h .= '<div class="util-block-success mb-2">';
					$h .= s("Vos prix ont été retirés, ils ne compteront pas dans le prochain relevé de {community}.", ['community' => encode($this->eStructureCommunity['name'])]);
				$h .= '</div>';
			} else {
				$h .= '<div class="util-block-success mb-2">';
					$h .= p("Votre prix est envoyé à {community}.", "Vos {value} prix sont envoyés à {community}.", $prices, ['community' => encode($this->eStructureCommunity['name'])]);
					$h .= ' '.p("Il comptera dans le prochain relevé.", "Ils compteront dans le prochain relevé.", $prices);
				$h .= '</div>';
			}

			if($eUser->notEmpty()) {

				$h .= '<div class="quotation-contribute-signup">';
					$h .= new \user\UserUi()->getSignUpStart($eUser);
					$h .= '<h2 class="text-center mb-2">'.s("Mes informations").'</h2>';
					$h .= new \user\UserUi()->signUp('/inscription/producteur', $eUser, $eInvite);
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce qui remplace la grille d'une ferme rattachée une fois ses prix confirmés, avec ce que dit sa
	 * page de prix au même geste (`SuggestionUi::getConfirmed()`) : jusqu'à quand ils comptent, et
	 * où les revoir. Le lien est absolu, la page vivant sur le domaine des réseaux.
	 */
	public function getStructureSent(string $validUntil): string {

		$h = '<div class="quotation-contribute-narrow">';

			$h .= '<div class="util-block-success mb-2">';
				$h .= '<p>'.s("Les prix de {farm} sont envoyés à {community}. Ils restent valables jusqu'au {date}.", [
					'farm' => encode($this->eStructureProducer['name']),
					'community' => encode($this->eStructureCommunity['name']),
					'date' => \util\DateUi::numeric($validUntil),
				]).'</p>';
				$h .= '<a href="'.\Lime::getUrl().QuotationUi::url($this->eStructureProducer).'" class="btn btn-white">'.s("Revoir mes prix").'</a>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Response::model()->describer($property, [
			'email' => s("Votre adresse e-mail"),
		]);

		switch($property) {

			case 'email' :
				$d->field = 'email';
				break;

		}

		return $d;

	}

}
?>
