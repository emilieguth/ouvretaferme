<?php
namespace proof;

/**
 * La réponse à un e-mail reçu à l'adresse de dépôt (E-7), rendue par le gabarit des e-mails du produit.
 * Son objet est le titre du bandeau, et chaque fichier importé mène à sa fiche.
 */
class MailUi {

	/**
	 * @return array [sujet, corps texte, corps HTML]
	 */
	public function getReply(Email $eEmail): array {

		$eStructure = $eEmail['eStructure'];

		return match($eEmail['reason']) {

			EmailLib::EXPIRED => \main\MailSoftwareUi::format(
				s("Votre e-mail n'a pas été importé"),
				heroTitle: s("Votre e-mail n'a pas été importé"),
				heroText: $this->hasSubject($eEmail) === FALSE ?
					s("L'adresse à laquelle vous avez envoyé votre e-mail le {date} a expiré. Renvoyez-le à l'adresse de dépôt de {structure}.", ['date' => $this->getDate($eEmail), 'structure' => encode($eStructure['name'])]) :
					s("L'adresse à laquelle vous avez envoyé « {subject} » le {date} a expiré. Renvoyez-le à l'adresse de dépôt de {structure}.", ['subject' => encode($eEmail['subject']), 'date' => $this->getDate($eEmail), 'structure' => encode($eStructure['name'])]),
				// L'adresse en vigueur ouvre le dépôt : la donner à un inconnu défait l'expiration de l'ancienne (R-3)
				facts: $this->isDepositor($eEmail) ? [s("Adresse de dépôt") => $eEmail['eProofAddress']->getEmail()] : NULL,
			),

			EmailLib::LIMIT => \main\MailSoftwareUi::format(
				s("Votre e-mail n'a pas été importé"),
				heroTitle: s("Votre e-mail n'a pas été importé"),
				heroText: $this->hasSubject($eEmail) === FALSE ?
					s("{structure} a reçu aujourd'hui autant d'e-mails que son adresse de dépôt en accepte par jour. Renvoyez votre e-mail demain.", ['structure' => encode($eStructure['name'])]) :
					s("{structure} a reçu aujourd'hui autant d'e-mails que son adresse de dépôt en accepte par jour. Renvoyez « {subject} » demain.", ['structure' => encode($eStructure['name']), 'subject' => encode($eEmail['subject'])]),
			),

			EmailLib::EMPTY => \main\MailSoftwareUi::format(
				s("Votre e-mail n'a pas été importé"),
				content: '<p style="margin: 0;">'.s("Votre e-mail n'avait ni pièce jointe ni texte, il n'a pas été importé.").'</p>',
				heroTitle: s("Votre e-mail n'a pas été importé"),
				heroText: $this->getOrigin($eEmail),
			),

			NULL => $this->getImport($eEmail),

		};

	}

	/**
	 * Ce qui a été importé et ce qui ne l'a pas été. Un fichier seul prend le bouton des e-mails
	 * analogues ; plusieurs se listent, chaque nom menant à sa fiche, puisqu'un bouton ne mène qu'à une
	 * fiche et que deux pièces jointes peuvent porter le même nom. Un expéditeur qui ne peut pas
	 * déposer ne reçoit que les nombres, sans lien (R-2) ni nom (R-4) (DM-5).
	 */
	protected function getImport(Email $eEmail): array {

		$cProof = $eEmail['cProof'];

		$imported = $cProof->count();
		$total = $eEmail['text'] ? 1 : $eEmail['files'];

		if($eEmail['text'] and $imported === 1) {
			$title = s("Votre e-mail a été importé en justificatif");
			$heroText = $this->hasSubject($eEmail) === FALSE ?
				s("Votre e-mail du {date} n'avait pas de pièce jointe, son texte devient un PDF.", ['date' => $this->getDate($eEmail)]) :
				s("Votre e-mail « {subject} » du {date} n'avait pas de pièce jointe, son texte devient un PDF.", ['subject' => encode($eEmail['subject']), 'date' => $this->getDate($eEmail)]);
		} else {
			$title = $this->getImportTitle($imported, $total);
			$heroText = $this->getOrigin($eEmail);
		}

		$content = '';

		// Le titre porte déjà les nombres, seule chose qu'un expéditeur qui ne peut pas déposer
		// reçoit : un nom de fichier, choisi par l'expéditeur, se refléterait vers une adresse usurpée (R-4)
		$refusals = $this->isDepositor($eEmail) ? $eEmail['refusals'] : [];

		if($imported > 1 and $this->isDepositor($eEmail)) {

			// La liste ne se détache que d'un refus qui la suit
			$margin = ($refusals === []) ? '0' : '0 0 12px 0';
			$content .= '<ul style="margin: '.$margin.'; padding-left: 20px;">';

			foreach($cProof as $eProof) {
				$content .= '<li style="padding: 3px 0;">'.\main\MailSoftwareUi::linkTag($this->getUrl($eEmail, $eProof)).encode($eProof['fileName']).'</a></li>';
			}

			$content .= '</ul>';

		}

		foreach($refusals as $position => [$name, $fail, $arguments]) {
			$margin = ($position === array_key_last($refusals)) ? '0' : '0 0 12px 0';
			$content .= '<p style="margin: '.$margin.';">'.$this->getRefusal($name, $fail, $arguments).'</p>';
		}

		if($imported === 1 and $this->isDepositor($eEmail)) {

			$eProof = $cProof->first();

			return \main\MailSoftwareUi::format(
				$title,
				content: $content,
				heroTitle: $title,
				heroText: $heroText,
				facts: [s("Fichier importé") => encode($eProof['fileName'])],
				buttonLabel: s("Voir le justificatif"),
				buttonUrl: $this->getUrl($eEmail, $eProof),
			);

		}

		return \main\MailSoftwareUi::format(
			$title,
			content: $content,
			heroTitle: $title,
			heroText: $heroText,
		);

	}

	protected function getImportTitle(int $imported, int $total): string {

		if($imported === $total) {
			return p("Votre justificatif a été importé", "Vos {value} justificatifs ont été importés", $imported, ['value' => $this->spell($imported)]);
		}

		if($imported === 0) {
			return p("Votre fichier n'a pas été importé", "Aucun de vos fichiers n'a été importé", $total);
		}

		return p("{imported} de vos {total} fichiers a été importé", "{imported} de vos {total} fichiers ont été importés", $imported, [
			'imported' => ucfirst($this->spell($imported)),
			'total' => $this->spell($total),
		]);

	}

	/**
	 * Le refus d'un fichier, nommé, dans les termes du dépôt (E-7d).
	 */
	public function getRefusal(string $name, string $fail, array $arguments): string {

		$name = encode($name);

		return match($fail) {
			'File::content.type' => s("{name} n'est pas importé. Ouvretaferme ne lit que les PDF et les photos en JPEG, PNG ou HEIC.", ['name' => $name]),
			'File::content.compress' => s("{name} n'est pas importé. Même compressé, il pèse {size}, et un justificatif ne dépasse pas {max}.", ['name' => $name, 'size' => ProofUi::getSize($arguments['size']), 'max' => ProofUi::getSize(ProofSetting::MAX_SIZE)]),
			'File::content.tooBig' => s("{name} n'est pas importé. Il pèse {size}, et un justificatif ne dépasse pas {max}.", ['name' => $name, 'size' => ProofUi::getSize($arguments['size']), 'max' => ProofUi::getSize(ProofSetting::MAX_SIZE)]),
			'File::content.heif' => s("{name} n'est pas importé. Cette photo HEIC ne se lit pas, enregistrez-la en JPEG.", ['name' => $name]),
			'File::content.truncated' => s("{name} n'est pas importé. Le fichier est incomplet.", ['name' => $name]),
			'File::content.locked' => s("{name} n'est pas importé. Il est protégé par un mot de passe.", ['name' => $name]),
			'File::content.duplicate' => s("{name} n'est pas importé. Ce fichier a déjà été déposé.", ['name' => $name]),
			'Proof::trialMax' => s("{name} n'est pas importé. Votre essai comprend {value} justificatifs, souscrivez à une offre pour en déposer d'autres.", ['name' => $name, 'value' => $arguments['max']]),
			default => s("{name} n'est pas importé. Le fichier n'a pas pu être lu.", ['name' => $name]),
		};

	}

	/**
	 * Les liens, les noms, l'objet et l'adresse en vigueur ne vont qu'à un membre qui peut déposer (DM-5) :
	 * choisis par l'expéditeur, ils se refléteraient vers l'adresse qu'il a usurpée (R-2 à R-4).
	 */
	protected function isDepositor(Email $eEmail): bool {
		return $eEmail['eUserDepositor']->notEmpty();
	}

	protected function hasSubject(Email $eEmail): bool {
		return ($eEmail['subject'] !== NULL and $this->isDepositor($eEmail));
	}

	protected function getOrigin(Email $eEmail): string {

		if($this->hasSubject($eEmail) === FALSE) {
			return s("En réponse à votre e-mail du {date}.", ['date' => $this->getDate($eEmail)]);
		}

		return s("En réponse à votre e-mail « {subject} » du {date}.", ['subject' => encode($eEmail['subject']), 'date' => $this->getDate($eEmail)]);

	}

	protected function getDate(Email $eEmail): string {
		return \util\DateUi::numeric($eEmail['createdAt'], \util\DateUi::DATE);
	}

	protected function getUrl(Email $eEmail, Proof $eProof): string {

		$url = $eEmail['isReader'] ?
			ProofUi::url($eProof, $eEmail['eStructure']) :
			ProofUi::urlMineProof($eProof, $eEmail['eStructure']);

		return \Lime::getUrl().$url;

	}

	/** Un nombre en lettres, comme les titres de la planche : « Vos trois justificatifs ». */
	protected function spell(int $number): string {
		return new \NumberFormatter(\L::getLang(), \NumberFormatter::SPELLOUT)->format($number);
	}

}
?>
