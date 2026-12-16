<?php
namespace taxReturn;

class Entry extends EntryElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function acceptRead(): bool {
		return ($this['isDeposited'] === FALSE);
	}

	public function acceptWrite(): bool {
		return ($this['isDeposited'] === FALSE);
	}

	public static function properties(\PropertyList $l): void {

		$l->property('associate')
			->replaceCheck(function(Associate $eAssociate): bool {
				return (
					$eAssociate->notEmpty() and
					Associate::model()
						->whereId($eAssociate)
						->whereFinancialYear($this['financialYear'])
						->exists()
				);
			});

		// Une ligne de détail construit son libellé ou sa clé, une case ni l'un ni l'autre : FP et FR
		// sont à la fois des cases et des groupes de lignes.
		$l->property('code')
			->replaceCheck(function(?string $code, \PropertyList $l): bool {

				if($l->hasProperty('associate')) {
					return (
						array_key_exists($code, ShareLib::CODES) or
						in_array($code, Form2065_2026Lib::PARTNER_CODES, TRUE)
					);
				}

				if($l->hasProperty('key') and in_array($code, EntryLib::KEYED, TRUE)) {
					return TRUE;
				}

				if($l->hasProperty('label') or $l->hasProperty('key')) {
					return array_key_exists($code, EntryLib::getLineGroups());
				}

				return in_array($code, EntryLib::getCases(), TRUE);

			});

		$l->property('key')
			->replaceCheck(function(?string $key, \PropertyList $l): bool {

				if($l->isBuilt('code') === FALSE) {
					return FALSE;
				}

				// La fiche nommée est-elle une cession de l'exercice, c'est la page qui le vérifie
				return match($this['code']) {
					FixedAssetLib::DEFERRED, FixedAssetLib::TITLE_ENTRY => ctype_digit((string)$key),
					ProvisionLib::COWS => in_array($key, ProvisionLib::COWS_COLUMNS, TRUE),
					default => in_array($key, EntryLib::getLineGroups()[$this['code']], TRUE),
				};

			})
			// Une société n'a pas de compte de l'exploitant, la réintégration n'y a pas de sens
			->addAfterCheck('individual', function(?string $key): bool {
				return (
					$key !== ResultLib::OPERATOR_DEBIT or
					$this['financialYear']->isIndividual()
				);
			});

		$l->property('label')
			->addAfterCheck('empty', function(?string $label): bool {
				return $label !== NULL;
			});

		// Le code est construit à la création et déjà là à la modification d'une ligne, qui ne le
		// reconstruit pas ; un code refusé n'est jamais posé, et son refus suffit. La colonne est nullable
		// pour les cases texte et l'effectif, qui ne construisent jamais value : une valeur vide est donc
		// toujours refusée.
		$l->property('value')
			->addBeforeCast('area', function(mixed &$value, \PropertyList $l): bool {

				if(
					$l->isBuilt('code') === FALSE or
					in_array($this['code'], ResultLib::AREAS, TRUE) === FALSE
				) {
					return TRUE;
				}

				$hectares = (string)($l->input['hectares'] ?? '');
				$ares = (string)($l->input['ares'] ?? '');

				if(
					ctype_digit($hectares.$ares) === FALSE or
					(int)$ares > 99
				) {
					return FALSE;
				}

				$value = (int)$hectares * 100 + (int)$ares;

				return TRUE;

			})
			// Le taux d'intérêt servi aux associés se saisit en pourcentage à deux décimales et s'enregistre en centièmes de
			// point, pour rester un entier comme les surfaces en ares
			->addBeforeCast('rate', function(mixed &$value, \PropertyList $l): bool {

				if(
					$l->isBuilt('code') === FALSE or
					$this['code'] !== Form2143_2026Lib::DETAILS_RATE or
					$value === NULL or
					$value === ''
				) {
					return TRUE;
				}

				if(
					is_string($value) === FALSE or
					preg_match('/^([0-9]+)(?:[.,]([0-9]{1,2}))?$/', $value, $match) !== 1
				) {
					return FALSE;
				}

				$value = (string)((int)$match[1] * 100 + (int)str_pad($match[2] ?? '', 2, '0'));

				return TRUE;

			})
			// Le cast en int tronque sans refuser, 640.5 deviendrait 640 : un montant décimal se refuse avant lui
			->addBeforeCast('integer', function(mixed &$value): bool {
				return (
					$value === NULL or
					$value === '' or
					is_int($value) or
					(is_string($value) and preg_match('/^-?[0-9]+$/', $value) === 1)
				);
			})
			// e7 : la part du résultat se saisit en valeur absolue dans la sous-colonne de son signe (R97), et
			// la sous-colonne déficit la rend négative. Sans sous-colonne postée, la valeur garde son signe.
			->addBeforeCast('column', function(mixed &$value, \PropertyList $l): bool {

				$column = $l->input['column'] ?? NULL;

				// Une valeur vide reste vide, pour que l'étape empty la refuse dans les deux sous-colonnes
				if(
					$column === NULL or
					$value === NULL or
					$value === ''
				) {
					return TRUE;
				}

				if(
					$l->isBuilt('code') === FALSE or
					$this['code'] !== ShareLib::RESULT or
					in_array($column, [ShareLib::PROFIT, ShareLib::DEFICIT], TRUE) === FALSE or
					(int)$value < 0
				) {
					return FALSE;
				}

				if($column === ShareLib::DEFICIT) {
					$value = -(int)$value;
				}

				return TRUE;

			})
			->addAfterCheck('empty', function(?int $value): bool {
				return $value !== NULL;
			})
			->addAfterCheck('positive', function(int $value): bool {
				return (
					$value >= 0 or
					($this->offsetExists('code') and $this['code'] === ShareLib::RESULT)
				);
			})
			->addAfterCheck('liability', function(int $value): bool {
				return (
					$this->offsetExists('code') === FALSE or
					$this['code'] !== ResultLib::VAT_LIABILITY or
					in_array($value, [ResultLib::VAT_LIABILITY_FULL, ResultLib::VAT_LIABILITY_PARTIAL], TRUE)
				);
			})
			->addAfterCheck('boolean', function(int $value): bool {

				if($this->offsetExists('code') === FALSE) {
					return TRUE;
				}

				$kind = EntryLib::getKind($this['code']);

				return (
					$kind === NULL or
					DeclarationLib::isBooleanKind($kind) === FALSE or
					in_array($value, [0, 1], TRUE)
				);

			})
			->addAfterCheck('percent', function(int $value): bool {
				return (
					$this->offsetExists('code') === FALSE or
					EntryLib::getKind($this['code']) !== DeclarationLib::PERCENT or
					$value <= 100
				);
			})
			->addAfterCheck('choice', function(int $value): bool {
				return (
					$this->offsetExists('code') === FALSE or
					DeclarationLib::isCase($this['code']) === FALSE or
					DeclarationLib::getKind($this['code']) !== DeclarationLib::CHOICE or
					in_array($value, DeclarationLib::CHOICES[$this['code']], TRUE)
				);
			});

		// Comme value, la colonne est nullable parce que les autres cases ne la construisent jamais
		$l->property('workforce')
			->addAfterCheck('empty', function(?float $workforce): bool {
				return $workforce !== NULL;
			});

		$l->property('text')
			->addAfterCheck('date', function(?string $text, \PropertyList $l): bool {

				if($l->isBuilt('code') === FALSE) {
					return TRUE;
				}

				// I11 : la date d'acquisition de titres cédés
				if($this['code'] === FixedAssetLib::TITLE_ENTRY) {
					return (
						$text !== NULL and
						\util\DateLib::isValid($text)
					);
				}

				return (
					EntryLib::getKind($this['code']) !== DeclarationLib::DATE or
					\util\DateLib::isValid($text)
				);

			});

	}

}
?>
