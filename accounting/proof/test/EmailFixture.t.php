<?php
namespace proof;

/**
 * Le décor des tests de la réception par e-mail : l'adresse de dépôt de la structure du décor, les
 * captures de Brevo rejouées vers elle, et les membres qui reçoivent ou non la réponse. Abstraite,
 * l'exécuteur la saute.
 *
 * Les captures (`test/brevo/`) sont anonymisées : chaque cas remplace le destinataire par l'adresse
 * du décor et l'identifiant de l'e-mail par un neuf, pour qu'aucun cas ne voie l'e-mail d'un autre.
 */
abstract class EmailFixtureTest extends ProofFixtureTest {

	const NOW = '2026-10-27 10:00:00';

	/** Le jeton de téléchargement de la pièce jointe de `email-attachment`. */
	const TOKEN = 'eyJmb2xkZXIiOiAiaW5ib3VuZC10ZXN0IiwgImZpbGVuYW1lIjogIjBkNmMyYTkxLWF0dGFjaG1lbnQtMSJ9';

	protected \company\ProofAddress $eProofAddress;

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::NOW);

		$this->eProofAddress = \company\ProofAddressLib::getCurrent($this->getStructureFull());

	}

	/**
	 * Une capture de Brevo envoyée à l'adresse du décor, `$item` remplaçant les champs de son e-mail.
	 */
	protected function getPayload(string $capture, array $item = []): array {

		$payload = json_decode(file_get_contents(__DIR__.'/brevo/'.$capture.'.json'), TRUE);

		$payload['items'][0] = array_replace($payload['items'][0], [
			'Uuid' => [bin2hex(random_bytes(16))],
			'Recipients' => [$this->eProofAddress->getEmail()],
		], $item);

		return $payload;

	}

	/**
	 * La réception, chaque pièce jointe téléchargée rendant son contenu de `$contents` par son jeton, un
	 * PDF neuf à défaut. Une pièce que la réception ne doit pas télécharger porte FALSE.
	 *
	 * @return Email[]
	 */
	protected function receive(array $payload, array $contents = []): array {

		return EmailLib::receive($payload, function(string $downloadToken) use($contents): string {

			$content = $contents[$downloadToken] ?? self::getPdf();

			if($content === FALSE) {
				throw new \Exception('la pièce '.$downloadToken.' ne devait pas être téléchargée');
			}

			return $content;

		});

	}

	protected function getAttachment(string $name, string $contentType, string $downloadToken, int $contentLength = 1000, ?string $contentId = NULL): array {

		$attachment = [
			'Name' => rawurlencode($name),
			'ContentType' => $contentType,
			'ContentLength' => $contentLength,
			'DownloadToken' => $downloadToken,
		];

		// Brevo n'envoie la clé qu'aux pièces citées dans le texte
		if($contentId !== NULL) {
			$attachment['ContentID'] = $contentId;
		}

		return $attachment;

	}

	protected function countEmails(): int {
		return Email::model()->count();
	}

	protected function countProofs(): int {
		return Proof::model()->count();
	}

	/**
	 * Un membre de la structure du décor, sous un rôle neuf qui ne porte que son accès à la comptabilité.
	 * `$fqn` est celui du rôle, `NULL` pour un rôle personnalisé, que lit `MemberLib::getDepositor()`.
	 */
	protected function createMember(string $accounting, bool $admin = FALSE, ?string $fqn = NULL, bool $accountingProof = TRUE): \user\User {

		$eUser = new \user\User([
			'firstName' => 'Justificatif',
			'lastName' => 'Décor',
			'email' => 'proof-email-'.uniqid().'@example.org',
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		// Hors build() : le domaine réservé et uniqid() assurent ce que build() vérifierait de l'adresse
		\user\UserLib::create($eUser);

		$eRole = new \structure\Role([
			'structure' => $this->eStructure,
			'name' => 'zz'.substr(uniqid(), -12),
			'fqn' => $fqn,
			'admin' => $admin,
			'accounting' => $accounting,
			'accountingProof' => $accountingProof,
		]);

		// Hors build() : le décor veut exactement ces droits, que le formulaire des rôles ne pose pas un par un
		\structure\Role::model()->insert($eRole);

		// Hors build(), comme le pose InviteLib::accept()
		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $this->eStructure,
			'role' => $eRole,
			'status' => \structure\Member::IN
		]));

		return $eUser;

	}

}
?>
