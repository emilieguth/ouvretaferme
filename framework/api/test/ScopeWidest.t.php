<?php
namespace api;

/**
 * Les lignes de l'écran de consentement : `ApiSetting::getNamesWidest()` ne garde que la ligne la plus large
 * de chaque domaine, et une ligne effacée ne doit jamais cacher un droit que le jeton n'ouvrirait pas par une
 * ligne montrée. Aucune base : la règle ne lit que les noms.
 *
 * Lancement : dev/test package=api file=ScopeWidest
 */
class ScopeWidestTest extends \Test {

	public function testDomainHidesItsUsage(): void {

		$this->assertEquals(['production:read'], ApiSetting::getNamesWidest(['production:read', 'production.parcel:read']), 'la lecture du domaine efface celle de l\'usage');
		$this->assertEquals(['production:read'], ApiSetting::getNamesWidest(['production:read', 'production.reference:read']), 'les référentiels aussi, décidé le 2026-11-05');
		$this->assertEquals(['production:write'], ApiSetting::getNamesWidest(['production:write', 'production.reference:read']), 'l\'écriture du domaine emporte sa lecture, qui ouvre les référentiels');

	}

	public function testWriteHidesItsRead(): void {

		$this->assertEquals(['production.parcel:write'], ApiSetting::getNamesWidest(['production.parcel:read', 'production.parcel:write']), 'l\'écriture d\'un usage efface sa lecture');
		$this->assertEquals(['production:write'], ApiSetting::getNamesWidest(['production.parcel:read', 'production:read', 'production:write']), 'une seule ligne au bout de la chaîne');

	}

	public function testNarrowerModeStays(): void {

		$this->assertEquals(['production:read', 'production.parcel:write'], ApiSetting::getNamesWidest(['production:read', 'production.parcel:write']), 'la lecture du domaine n\'écrit pas le parcellaire');

	}

	/** Les justificatifs sont un usage de la comptabilité, dont la phrase dit ce que dit la leur (décidé le 2026-11-05). */
	public function testAccountingHidesProofs(): void {

		$this->assertEquals(['accounting:write'], ApiSetting::getNamesWidest(['accounting:write', 'accounting.proof:write']), 'la comptabilité efface les justificatifs en écriture');
		$this->assertEquals(['accounting:read'], ApiSetting::getNamesWidest(['accounting:read', 'accounting.proof:read']), 'et en lecture');
		$this->assertEquals(['accounting:read', 'accounting.proof:write'], ApiSetting::getNamesWidest(['accounting:read', 'accounting.proof:write']), 'la lecture de la comptabilité laisse le dépôt');

	}

	public function testDuplicate(): void {

		$this->assertEquals(['production:read'], ApiSetting::getNamesWidest(['production:read', 'production:read']), 'un scope demandé deux fois ne s\'efface pas lui-même');
		$this->assertEquals(['production.parcel:read'], ApiSetting::getNamesWidest(['production.parcel:read']), 'un scope seul reste montré');
		$this->assertEquals([], ApiSetting::getNamesWidest([]), 'rien demandé, rien montré');

	}

	/**
	 * Toutes les paires de scopes : chaque scope effacé est ouvert par un scope montré, au sens du contrôle des
	 * routes (`ApiSetting::getEnclosingScopes()`), le `:read` d'un `:write` étant ajouté au jeton. Un scope
	 * ajouté plus tard passe ce contrôle sans qu'on écrive de cas.
	 */
	public function testNothingHidden(): void {

		$names = array_merge(ApiSetting::PERSONAL_SCOPE_NAMES, ApiSetting::OAUTH_SCOPE_NAMES);
		$hidden = [];

		foreach($names as $first) {
			foreach($names as $second) {

				$shown = ApiSetting::getNamesWidest([$first, $second]);

				if($shown === []) {
					$hidden[] = $first.' + '.$second.' : aucune ligne';
				}

				foreach(array_diff([$first, $second], $shown) as $removed) {
					if($this->isOpened($removed, $shown) === FALSE) {
						$hidden[] = $first.' + '.$second.' : '.$removed;
					}
				}

			}
		}

		$this->assertEquals([], $hidden, 'scope effacé de l\'écran sans qu\'une ligne montrée ne l\'ouvre');

	}

	private function isOpened(string $name, array $shown): bool {

		$openers = ApiSetting::getEnclosingScopes($name);

		if(str_ends_with($name, ':read')) {
			$openers = array_merge($openers, ApiSetting::getEnclosingScopes(substr($name, 0, -strlen(':read')).':write'));
		}

		return (array_intersect($openers, $shown) !== []);

	}

}
?>
