<?php
namespace quotation;

/**
 * L'invitation d'une ferme par un réseau à renseigner ses prix.
 *
 * Le réseau tape les adresses de ses fermes, chacune reçoit un e-mail avec son lien
 * personnel. La ligne garde la trace de l'envoi : c'est elle qui empêche d'écrire deux
 * fois à la même adresse, et le jeton qui ramène la ferme sur sa réponse.
 */
class InvitationLib extends InvitationCrud {

	/**
	 * L'invitation n'a qu'une propriété à construire : l'adresse de la ferme.
	 * `community` vient de la session.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['email'];
	}

	public static function create(Invitation $e): void {

		$e['token'] = $e->getNewToken();

		parent::create($e);

	}

	/**
	 * La dernière invitation qu'un réseau a envoyée à cette adresse.
	 *
	 * Sans limite de temps : une invitation reçue deux fois du même réseau se lit comme
	 * une relance, et ce n'est pas à l'invité de la subir. Un réseau relance par la roue
	 * de ses relevés, pas par une seconde invitation.
	 */
	public static function getSent(\structure\Structure $eStructureCommunity, string $email): Invitation {

		return Invitation::model()
			->select(['id', 'createdAt'])
			->whereCommunity($eStructureCommunity)
			->whereEmail($email)
			->sort(['createdAt' => SORT_DESC])
			->get();

	}

	public static function getAttached(\structure\Structure $eStructureCommunity, string $email): \structure\Structure {

		$cStructure = \structure\Affiliation::model()
			->select(['structureProducer'])
			->whereStructureCommunity($eStructureCommunity)
			->getColumn('structureProducer');

		return \structure\Structure::model()
			->select(['id', 'name'])
			->whereId('IN', $cStructure)
			->whereLegalEmail($email)
			->sort(['name' => SORT_ASC])
			->get();

	}

	/**
	 * Les fermes qu'un réseau a invitées à renseigner ses prix, avec leur réponse.
	 *
	 * La réponse est chargée par le lien personnel et non par l'adresse : deux fermes
	 * peuvent partager une boîte, et c'est le jeton qui les distingue.
	 */
	public static function getByCommunity(\structure\Structure $eStructureCommunity): \Collection {

		return Invitation::model()
			->select(['id', 'email', 'token', 'respondedAt', 'createdAt'])
			->whereCommunity($eStructureCommunity)
			->sort(['createdAt' => SORT_DESC])
			->getCollection();

	}

	/**
	 * L'invitation d'un lien personnel. Élément vide si le jeton ne désigne rien.
	 */
	public static function getByToken(string $token): Invitation {

		return Invitation::model()
			->select(['id', 'community', 'email', 'token', 'respondedAt'])
			->whereToken($token)
			->get();

	}

	/**
	 * Invite des fermes du réseau dans une collecte, une adresse par ligne, chacune avec son lien
	 * personnel.
	 *
	 * Tout ou rien : une seule adresse refusée et aucune invitation n'est écrite ni envoyée. Le
	 * réseau corrige sa liste et la renvoie entière, sans avoir à trier celles qui sont parties.
	 */
	public static function inviteCommunity(\structure\Structure $eStructureCommunity, string $lines, Collect $eCollect): \Collection {

		$emails = self::getEmails($lines);

		$fw = new \FailWatch();

		// Avant tout `build()`, dont l'étape `duplicate` lit la base une fois par adresse.
		if($emails === []) {
			Invitation::fail('emails.empty');
		} else if(count($emails) > QuotationSetting::INVITATION_COMMUNITY) {
			Invitation::fail('emails.limit');
		}

		$fw->validate();

		$cInvitation = new \Collection();

		foreach($emails as $email) {

			$eInvitation = new Invitation([
				'community' => $eStructureCommunity,
			]);

			// Chaque refus se range sous la zone de texte, seul champ du formulaire.
			$eInvitation->build(['email'], ['email' => $email], new \PropertyList()->setWrapper(fn(string $property): string => 'emails'));

			$cInvitation[] = $eInvitation;

		}

		$fw->validate();

		$eCustomize = \mail\CustomizeLib::getByType($eStructureCommunity, CommunityMail::CUSTOMIZE_INVITATION);

		foreach($cInvitation as $eInvitation) {

			self::create($eInvitation);

			self::send($eStructureCommunity, $eInvitation, $eCollect, $eCustomize);

		}

		return $cInvitation;

	}

	/**
	 * Les adresses d'une zone de texte, une par ligne, sans ligne vide ni adresse répétée.
	 *
	 * La casse se replie ici pour le seul dédoublonnage : c'est `build()` qui écrit l'adresse.
	 */
	private static function getEmails(string $lines): array {

		$emails = [];

		foreach(preg_split('/\R/', $lines) as $line) {

			$email = trim($line);

			if($email !== '') {
				$emails[mb_strtolower($email)] = $email;
			}

		}

		return array_values($emails);

	}

	/**
	 * Les invitations d'un réseau restées sans réponse **active**.
	 *
	 * L'état de la réponse et non `respondedAt` : une réponse retirée par le réseau
	 * laisse la date en place, et la ferme est alors bien à relancer.
	 */
	public static function getPendingByCommunity(\structure\Structure $eStructureCommunity, \Collection $cResponse): \Collection {

		$answered = [];

		foreach($cResponse as $eResponse) {

			if($eResponse['invitation']->notEmpty()) {
				$answered[$eResponse['invitation']['id']] = TRUE;
			}

		}

		return self::getByCommunity($eStructureCommunity)->find(
			fn(Invitation $eInvitation) => array_key_exists($eInvitation['id'], $answered) === FALSE
		);

	}

	public static function getUrl(\structure\Structure $eStructureCommunity, Invitation $eInvitation, Collect $eCollect): string {
		return ResponseUi::withCollect(ResponseUi::urlInvitation($eStructureCommunity->community(), $eInvitation['token']), $eCollect);
	}

	/**
	 * Écrit à une ferme invitée, avec son lien personnel, dans les mots du réseau quand il les a écrits.
	 */
	private static function send(\structure\Structure $eStructureCommunity, Invitation $eInvitation, Collect $eCollect, \mail\Customize $eCustomize): void {

		$content = new MailUi()->getCommunityInvitationMail(
			$eStructureCommunity,
			$eCollect,
			CommunityMail::CUSTOMIZE_INVITATION,
			self::getUrl($eStructureCommunity, $eInvitation, $eCollect),
			TRUE,
			...CommunityMailLib::getCustomized($eCustomize)
		);

		new \mail\SendLib()
			->setTo($eInvitation['email'])
			->setContent(...$content)
			->send();

	}

	/**
	 * Date la première réponse arrivée par ce lien.
	 *
	 * Une seule fois : c'est « a répondu », pas « a répondu la dernière fois ». Ce qui
	 * décide d'une relance est l'existence d'une réponse **active**, pas cette date, qui
	 * ne sert qu'à dire depuis quand le lien a servi.
	 */
	public static function markResponded(Invitation $eInvitation): void {

		if($eInvitation['respondedAt'] !== NULL) {
			return;
		}

		$eInvitation['respondedAt'] = new \Sql('NOW()');

		self::update($eInvitation, ['respondedAt']);

	}

}
?>
