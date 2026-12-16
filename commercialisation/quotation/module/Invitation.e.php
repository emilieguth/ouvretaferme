<?php
namespace quotation;

class Invitation extends InvitationElement {

	public function canRead(): bool {
		return TRUE;
	}

	/**
	 * Le jeton du lien personnel. Quinze octets rendent trente caractères, la
	 * longueur exacte que la colonne fixe.
	 */
	public function getNewToken(): string {
		return bin2hex(random_bytes(15));
	}

	public static function properties(\PropertyList $l): void {

		$l->property('email')
			->addAfterCast('lowercase', function(?string &$email): bool {

				if($email !== NULL) {
					$email = mb_strtolower($email);
				}

				return TRUE;

			})
			->addAfterCheck('duplicate', function(string $email, \PropertyList $l, string $wrapper): bool {

				$this->expects(['community']);

				$eInvitation = InvitationLib::getSent($this['community'], $email);

				if($eInvitation->empty()) {
					return TRUE;
				}

				// Une étape qui rend FALSE ne passe au message que l'élément et la valeur : la date
				// voyage par l'exception (`framework/core/Data.php`, capture de `FailException`), et le
				// champ avec elle, `Fail::log()` prenant celui de l'exception. L'adresse aussi : un
				// réseau en invite plusieurs d'un coup, et le message doit dire laquelle.
				throw new \FailException('quotation\Invitation::email.duplicate', ['date' => $eInvitation['createdAt'], 'email' => $email], $wrapper);

			})
			->addAfterCheck('attached', function(string $email, \PropertyList $l, string $wrapper): bool {

				$this->expects(['community']);

				$eStructureProducer = InvitationLib::getAttached($this['community'], $email);

				if($eStructureProducer->empty()) {
					return TRUE;
				}

				throw new \FailException('quotation\Invitation::email.attached', ['farm' => $eStructureProducer['name'], 'eStructureCommunity' => $this['community'], 'email' => $email], $wrapper);

			});

	}

}
?>
