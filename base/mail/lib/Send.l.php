<?php
namespace mail;

/**
 * L'envoi de \main\MailLib, augmenté de la table des e-mails : chaque e-mail s'enregistre avec son
 * contact, son client et sa campagne, puis part par un prestataire, en dev tout de suite, ailleurs
 * par la tâche mail/cron/send.
 */
class SendLib extends \main\MailLib {

	protected \selling\Customer|null $eCustomer = NULL;
	protected \selling\Campaign|null $eCampaign = NULL;
	protected ?string $template = NULL;
	protected ?\Closure $autoCreateCallback = NULL;
	protected bool $autoReplied = FALSE;

	/**
	 * Les pièces déjà stockées que l'e-mail cite sans les recopier, celle d'une campagne pour chacun
	 * de ses destinataires. Celles d'`addAttachment()` ne sont stockées qu'à l'envoi (`record()`).
	 */
	protected \Collection $cAttachmentStored;

	public function __construct() {
		parent::__construct();
		$this->cAttachmentStored = new \Collection();
	}

	public function setCustomer(\selling\Customer $eCustomer): static {
		$this->eCustomer = $eCustomer;
		return $this;
	}

	public function setCampaign(\selling\Campaign $eCampaign): static {
		$this->eCampaign = $eCampaign;
		return $this;
	}

	public function setTemplate(string $template): static {
		$this->template = $template;
		return $this;
	}

	public function setAutoCreateCallback(?\Closure $callback): static {
		$this->autoCreateCallback = $callback;
		return $this;
	}

	/**
	 * Une réponse automatique à un e-mail reçu : elle part avec `Auto-Submitted: auto-replied` (RFC 3834),
	 * pour qu'un répondeur d'absence en face ne réponde pas à son tour.
	 */
	public function setAutoReplied(): static {
		$this->autoReplied = TRUE;
		return $this;
	}

	public function addStoredAttachment(Attachment $eAttachment): static {
		$this->cAttachmentStored[$eAttachment['id']] = $eAttachment;
		return $this;
	}

	public function reset() {
		parent::reset();
		$this->eCustomer = NULL;
		$this->eCampaign = NULL;
		$this->autoCreateCallback = NULL;
		$this->autoReplied = FALSE;
		$this->cAttachmentStored = new \Collection();
	}

	protected static function getEmailName(): string {
		return MailSetting::$emailName;
	}

	protected static function getEmailFrom(): string {
		return MailSetting::EMAIL_FROM;
	}

	protected static function getDevSendOnly(): array {
		return MailSetting::$devSendOnly;
	}

	protected function deliver(): void {

		$eEmail = $this->record();

		if(LIME_ENV === ENV_DEV) {
			self::doSend($eEmail);
		}

	}

	/**
	 * Enregistre l'e-mail en attente, avec ses pièces : celles d'`addAttachment()` se stockent ici, à
	 * la structure de l'envoi, qui n'est connue qu'à ce moment, et un e-mail jamais envoyé ne laisse
	 * donc aucune pièce.
	 */
	protected function record(): Email {

		$attachments = $this->cAttachmentStored->getIds();

		foreach($this->attachments as $attachment) {

			$eAttachment = new Attachment([
				'structure' => $this->eStructure ?? new \structure\Structure(),
				'name' => $attachment['name'],
				'type' => $attachment['type'],
				'content' => $attachment['content'],
			]);

			AttachmentLib::create($eAttachment);

			$attachments[] = $eAttachment['id'];

		}

		$provider = ProviderLib::choose(MailSetting::$activeProviders, ProviderLib::getProviders());

		$eEmail = new \mail\Email([
			'structure' => $this->eStructure ?? new \structure\Structure(),
			'customer' => $this->eCustomer ?? new \selling\Customer(),
			'campaign' => $this->eCampaign ?? new \selling\Campaign(),
			'html' => $this->bodyHtml,
			'text' => $this->bodyText,
			'subject' => $this->subject,
			'fromEmail' => $this->fromEmail ?? MailSetting::EMAIL_FROM,
			'fromName' => $this->fromName ?? MailSetting::$emailName,
			'to' => $this->to,
			'bcc' => $this->bcc,
			'replyTo' => $this->replyTo,
			'autoReplied' => $this->autoReplied,
			'attachments' => ($attachments === []) ? NULL : $attachments,
			'hasAttachment' => ($attachments !== []),
			'provider' => $provider,
		]);

		if($eEmail['structure']->notEmpty()) {
			$eContact = ContactLib::getByEmail($eEmail, autoCreate: TRUE, autoCreateCallback: $this->autoCreateCallback);
		} else {
			$eContact = new Contact();
		}

		$eEmail['contact'] = $eContact;

		\mail\Email::model()->insert($eEmail);

		return $eEmail;

	}

	/**
	 * Sends all waiting emails
	 *
	 */
	public static function sendWaiting(): void {

		$cEmail = \mail\Email::model()
			->select(Email::getSelection())
			->whereStatus(\mail\Email::WAITING)
			->getCollection();

		// Les e-mails d'une campagne se suivent et citent la même pièce : elle se lit une fois pour
		// tous, et seule la dernière lue reste en mémoire.
		$cAttachment = new \Collection();

		foreach($cEmail as $eEmail) {

			$affected = \mail\Email::model()
				->whereStatus(Email::WAITING)
				->update($eEmail, ['status' => \mail\Email::SENDING]);

			if($affected > 0) {
				$cAttachment = self::doSend($eEmail, $cAttachment);
			}

		}

		AttachmentLib::clean();

	}

	/**
	 * Rend les pièces lues, que l'appelant repasse à l'e-mail suivant.
	 */
	private static function doSend(Email $eEmail, \Collection $cAttachmentPrevious = new \Collection()): \Collection {

		$eEmail['cAttachment'] = self::getAttachments($eEmail, $cAttachmentPrevious);

		try {

			// Sur une instance coupée, l'e-mail est jeté et suit le chemin d'un envoi réussi : aucun fournisseur
			// n'est appelé, et l'écran qui attend l'envoi le voit partir au lieu d'afficher une panne.
			if(\main\MainSetting::isCutOff() === FALSE) {
				ProviderLib::send($eEmail);
			}

			$eEmail['sentAt'] = new \Sql('NOW()');
			$eEmail['status'] = Email::SENT;
			$eEmail['attachments'] = NULL;

			\mail\Email::model()
				->select('sentAt', 'status', 'attachments')
				->update($eEmail);

		} catch(\Exception $e) {

			// Un 400 est un refus de ce qu'on a envoyé, pas une panne du fournisseur : adresse mal
			// formée, pièce jointe refusée, champ invalide. Il se reproduit à chaque campagne sur les
			// mêmes contacts et noyait les alertes qui, elles, demandent une intervention. Le mail
			// passe en ERROR_PROVIDER, où l'écran de campagne le montre déjà comme bloqué.
			//
			// Tout le reste continue de remonter : 401 et 403 disent une clé morte, 402 un quota
			// épuisé, 429 un débit dépassé, les 5xx et les erreurs de transport une panne. Aucun de
			// ceux-là ne se règle en corrigeant un contact.
			if($e->getCode() !== 400) {
				trigger_error($eEmail['provider'].' mail error with mail #'.$eEmail['id'].' ('.$e->getMessage().')');
			}

			\mail\Email::model()->update($eEmail, ['status' => Email::ERROR_PROVIDER]);

		}

		ContactLib::updateEmailStatus($eEmail);

		return $eEmail['cAttachment'];

	}

	private static function getAttachments(Email $eEmail, \Collection $cAttachmentPrevious): \Collection {

		if($eEmail['attachments'] === NULL) {
			return new \Collection();
		}

		$ids = $eEmail['attachments'];
		$idsPrevious = $cAttachmentPrevious->getIds();

		sort($ids);
		sort($idsPrevious);

		if($ids === $idsPrevious) {
			return $cAttachmentPrevious;
		}

		return AttachmentLib::getContentByIds($eEmail['attachments']);

	}

}
?>
