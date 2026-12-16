<?php
namespace mail;

/**
 * Les pièces jointes des e-mails, stockées une fois quel que soit le nombre d'e-mails qui les citent
 * par leur id (`Email.attachments`). Une pièce ne vit que le temps de l'envoi : `clean()` la supprime
 * dès que plus rien ne doit la lire.
 */
class AttachmentLib extends AttachmentCrud {

	/**
	 * Le délai pendant lequel une pièce neuve ne se nettoie pas. Une pièce se crée avant les e-mails
	 * qui la citent (`SendLib::deliver()`), et une campagne passe à SENT avant d'insérer les siens
	 * (`CampaignLib::sendConfirmed()`) : sans ce délai, un nettoyage lancé par une autre tâche entre
	 * les deux supprimerait une pièce qui va être citée.
	 */
	const GRACE = '1 HOUR';

	/**
	 * Le délai d'une pièce téléversée qu'aucune campagne ne cite encore : le formulaire qui l'a reçue
	 * peut rester ouvert le temps d'écrire la campagne, qui ne la cite qu'à l'enregistrement.
	 */
	const GRACE_UPLOAD = '1 DAY';

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['name', 'type', 'content'];
	}

	public static function getContentByIds(array $ids): \Collection {

		return Attachment::model()
			->select(['id', 'name', 'type', 'content'])
			->whereId('IN', $ids)
			->getCollection(index: 'id');

	}

	/**
	 * Une copie que nul autre ne cite, à la même structure : une campagne ne partage jamais sa pièce,
	 * dont le nettoyage suit son propre envoi.
	 */
	public static function duplicate(Attachment $e): Attachment {

		$eAttachmentSource = Attachment::model()
			->select(['structure', 'name', 'type', 'content', 'upload'])
			->whereId($e['id'])
			->get();

		$eAttachment = new Attachment($eAttachmentSource->extracts(['structure', 'name', 'type', 'content', 'upload']));

		self::create($eAttachment);

		return $eAttachment;

	}

	/**
	 * Supprime les pièces que plus rien ne lira : ni un e-mail en attente, ni une campagne programmée
	 * ou partie depuis moins de `GRACE`. Une pièce retirée ou remplacée dans une campagne part par le
	 * même chemin, et une pièce téléversée pour une campagne jamais enregistrée après `GRACE_UPLOAD`.
	 *
	 * Lancé par `SendLib::sendWaiting()` toutes les deux secondes. La méthode ne s'arrête après la
	 * première lecture que si aucune pièce n'a passé `GRACE` ; une campagne programmée ou un formulaire
	 * ouvert depuis plus longtemps en garde une, et les trois lectures partent alors à chaque passage.
	 * Elles restent courtes : une pièce ne survit pas à son envoi, et les deux autres lectures passent
	 * par l'index de `Email.status` et celui de `Campaign.attachment`.
	 */
	public static function clean(): void {

		$grace = date('Y-m-d H:i:s', \Clock::shift('NOW - '.self::GRACE));
		$graceUpload = date('Y-m-d H:i:s', \Clock::shift('NOW - '.self::GRACE_UPLOAD));

		$cAttachment = Attachment::model()
			->select(['id', 'upload', 'createdAt'])
			->whereCreatedAt('<', $grace)
			->getCollection(index: 'id');

		if($cAttachment->empty()) {
			return;
		}

		$attachmentsWaiting = Email::model()
			->whereStatus('IN', [Email::WAITING, Email::SENDING])
			->whereAttachments('!=', NULL)
			->getColumn('attachments');

		$idsKept = array_merge(...array_values($attachmentsWaiting));

		$cCampaign = \selling\Campaign::model()
			->select(['id', 'attachment', 'status', 'sentAt'])
			->whereAttachment('IN', $cAttachment->getIds())
			->getCollection();

		// Une pièce n'est citée que par une campagne au plus, `CampaignLib::create()` dupliquant celle
		// qu'une autre cite déjà
		$cCampaignByAttachment = new \Collection();

		foreach($cCampaign as $eCampaign) {
			$cCampaignByAttachment[$eCampaign['attachment']['id']] = $eCampaign;
		}

		foreach($cAttachment as $eAttachment) {

			if(in_array($eAttachment['id'], $idsKept)) {
				continue;
			}

			if($cCampaignByAttachment->offsetExists($eAttachment['id'])) {

				$eCampaign = $cCampaignByAttachment[$eAttachment['id']];

				if(
					$eCampaign['status'] === \selling\Campaign::CONFIRMED or
					$eCampaign['sentAt'] > $grace
				) {
					continue;
				}

				\selling\CampaignLib::detachAttachment($eCampaign);

			} else if(
				$eAttachment['upload'] and
				$eAttachment['createdAt'] > $graceUpload
			) {
				continue;
			}

			self::delete($eAttachment);

		}

	}

}
?>
