<?php
namespace proof;

class Cashflow extends CashflowElement {

	public static function getSelection(): array {

		return parent::getSelection() + self::getWrittenSelection() + [
			'proof' => Proof::getLinkSelection(),
			'cashflow' => ['date', 'amount', 'memo', 'name', 'type', 'status'],
		];

	}

	// Ce que acceptDeleteWritten() lit du justificatif : une écriture le porte-t-elle, l'une d'elles est-elle
	// rattachée à l'opération bancaire de ce rapprochement, l'opération a-t-elle des écritures toutes passées avant
	// lui, et l'une de celles qui le retiennent est-elle verrouillée
	public static function getWrittenSelection(): array {

		// Le groupe entier par son hash : la charge écrite contre la banque n'est pas elle-même rattachée à l'opération.
		// Une jointure par clé, et non un `id IN (…) OR hash IN (…)`, qui parcourrait toutes les écritures à chaque rapprochement.
		$existsOperation = function(string ...$conditions): string {

			$exists = [];

			foreach(['s2.id = s1.operation', 's2.hash = s1.hash'] as $on) {

				$mOperationCashflow = new \journal\OperationCashflowModel()
					->join(new \journal\OperationModel(), $on)
					->where('s1.cashflow = m1.cashflow');

				foreach($conditions as $condition) {
					$mOperationCashflow->where($condition);
				}

				$exists[] = $mOperationCashflow->existsSql();

			}

			return '('.implode(' OR ', $exists).')';

		};

		// Une écriture du justificatif validée ou déclarée, que la raison d'un refus ne propose pas de supprimer
		$mProofOperationLocked = fn() => new OperationModel()
			->join(new \journal\OperationModel(), 's2.hash = s1.hash')
			->where('s1.proof = m1.proof')
			->where('s2.number IS NOT NULL OR s2.vatDeclaration IS NOT NULL');

		return [
			'cashflowWrittenBefore' => new \Sql('('.$existsOperation().' AND NOT '.$existsOperation('s2.createdAt >= m1.createdAt').')', 'bool'),
			'cashflowWrittenAfterLocked' => new \Sql($existsOperation('s2.createdAt >= m1.createdAt', 's2.number IS NOT NULL OR s2.vatDeclaration IS NOT NULL'), 'bool'),
			'proofWritten' => new \Sql(new OperationModel()->whereProof(new \Sql('m1.proof'))->existsSql(), 'bool'),
			'proofWrittenCashflow' => new \Sql(
				new OperationModel()
					->whereProof(new \Sql('m1.proof'))
					->where(new \journal\OperationCashflowModel()->where('t1.cashflow = m1.cashflow AND t1.hash = s1.hash')->existsSql('t'))
					->existsSql(),
				'bool'
			),
			'proofWrittenLocked' => new \Sql($mProofOperationLocked()->existsSql(), 'bool'),
			'proofWrittenCashflowLocked' => new \Sql(
				$mProofOperationLocked()
					->where(new \journal\OperationCashflowModel()->where('t1.cashflow = m1.cashflow AND t1.hash = s1.hash')->existsSql('t'))
					->existsSql(),
				'bool'
			),
		];

	}

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function acceptCreate(): bool {
		return new Proof()->acceptCreate();
	}

	// Détacher vaut dans les deux offres (CL-53, décidé le 2026-10-03), et plus du tout hors offre
	// (CL-44) : en Gestion, le justificatif déjà effacé se détache sans son fichier et se rattache
	// ailleurs. Seul le passé ne se réécrit pas : un rattachement d'un exercice clos reste (R-23),
	// alors que rattacher y reste permis (CL-49).
	public function acceptDelete(): bool {

		return (
			$this->acceptDeleteOpen() and
			$this->acceptDeleteWritten()
		);

	}

	public function acceptDeleteOpen(): bool {

		$this->expects(['cashflow' => ['date']]);

		return (
			new Proof()->acceptCreate() and
			ProofLib::isClosedDate($this['cashflow']['date']) === FALSE
		);

	}

	/**
	 * Le rapprochement ne se défait pas sous une écriture qui dépend de l'opération bancaire : l'opération
	 * attribuée depuis lui, ou une écriture du justificatif rattachée à cette opération. En trésorerie, toute écriture du
	 * justificatif en dépend, la charge s'y écrivant contre la banque. À l'engagement, une facture « Pas encore
	 * payé » ne doit rien à l'opération : elle laisse détacher un rapprochement faux, même numérotée
	 * (décidé le 2026-11-09).
	 * L'opération attribuée ne retient le rapprochement que par des écritures passées depuis lui : aucune
	 * écriture ne vient du justificatif avant qu'il soit rapproché, la saisie depuis la fiche et l'attribution
	 * depuis la banque ne lisant que les justificatifs déjà rapprochés (`WritingLib::getCashflowPayment()`,
	 * `WritingLib::prepareCashflow()`). Celles d'avant, même validées, laissent détacher un rapprochement
	 * fait par erreur (décidé le 2026-11-19).
	 */
	public function acceptDeleteWritten(): bool {

		$this->expects(['proofWritten', 'proofWrittenCashflow', 'cashflowWrittenBefore', 'cashflow' => ['date', 'status']]);

		return (
			self::isWritten($this['cashflow']['date'], $this['proofWritten'], $this['proofWrittenCashflow']) === FALSE and
			self::isAllocatedSince($this['cashflow']['status'], $this['cashflowWrittenBefore']) === FALSE
		);

	}

	/**
	 * Une opération attribuée dont les écritures ne sont pas toutes antérieures au rapprochement : passées depuis,
	 * ou absentes, l'attribution n'ayant alors rien écrit que la transaction voie déjà. Lue aussi sous verrou par
	 * `CashflowLib::lockDeleteWritten()`.
	 */
	public static function isAllocatedSince(string $status, bool $writtenBefore): bool {

		return (
			$status === \bank\Cashflow::ALLOCATED and
			$writtenBefore === FALSE
		);

	}

	// Une écriture du justificatif qui retient le rapprochement (isWritten()) est-elle validée ou déclarée
	public function isWrittenLocked(): bool {

		$this->expects(['proofWrittenLocked', 'proofWrittenCashflowLocked', 'cashflow' => ['date']]);

		return self::isAccrualDate($this['cashflow']['date']) ? $this['proofWrittenCashflowLocked'] : $this['proofWrittenLocked'];

	}

	// Une écriture passée sur l'opération bancaire depuis le rapprochement, qui le retient, est-elle validée ou déclarée
	public function isWrittenAfterLocked(): bool {

		$this->expects(['proofWritten', 'proofWrittenCashflow', 'cashflowWrittenAfterLocked', 'cashflow' => ['date', 'status']]);

		return (
			self::isWritten($this['cashflow']['date'], $this['proofWritten'], $this['proofWrittenCashflow']) === FALSE and
			$this['cashflow']['status'] === \bank\Cashflow::ALLOCATED and
			$this['cashflowWrittenAfterLocked']
		);

	}

	/**
	 * Le rapprochement est retenu par des écritures validées ou prises dans une déclaration de TVA, que rien
	 * ne supprime : aucun geste ne le libère, et l'écran ne propose pas de l'annuler (décidé le 2026-11-19).
	 * Un exercice clos n'en est pas, il garde son entrée éteinte.
	 */
	public function isDeleteLocked(): bool {

		return (
			$this->acceptDeleteOpen() and
			$this->acceptDeleteWritten() === FALSE and
			($this->isWrittenLocked() or $this->isWrittenAfterLocked())
		);

	}

	/**
	 * Une écriture du justificatif retient-elle le rapprochement d'une opération de cette date : toute écriture
	 * en trésorerie, une écriture rattachée à cette opération à l'engagement. Lue aussi sous verrou par
	 * `CashflowLib::lockDeleteWritten()`.
	 */
	public static function isWritten(string $date, bool $written, bool $writtenCashflow): bool {

		return self::isAccrualDate($date) ? $writtenCashflow : $written;

	}

	// La règle d'isWritten() que suit l'opération du rapprochement, pour que la raison affichée d'un refus soit celle qui l'a jugé
	public function isWrittenAccrual(): bool {

		$this->expects(['cashflow' => ['date']]);

		return self::isAccrualDate($this['cashflow']['date']);

	}

	// L'exercice de l'opération, et non celui de la page : l'année de la bascule, les deux ne tiennent pas les mêmes comptes
	private static function isAccrualDate(string $date): bool {

		return ProofLib::getFinancialYear($date)->isAccrualEnabled();

	}

	public static function properties(\PropertyList $l): void {

		$l->property('proof')
			->addAfterCheck('empty', function(Proof &$eProof): bool {

				$eProof = ProofLib::getById($eProof);

				return $eProof->exists();

			})
			->addAfterCheck('attach', function(Proof $eProof): bool {
				return ($eProof->exists() === FALSE or $eProof->acceptAttach());
			});

		$l->property('cashflow')
			->addAfterCheck('empty', function(\bank\Cashflow &$eCashflow): bool {

				$eCashflow = \bank\CashflowLib::getById($eCashflow, ['id', 'date', 'status']);

				return $eCashflow->exists();

			})
			->addAfterCheck('attachable', function(\bank\Cashflow $eCashflow): bool {
				return CashflowLib::isAttachable($eCashflow);
			})
			->addAfterCheck('already', function(\bank\Cashflow $eCashflow, \PropertyList $l): bool {

				if($l->isBuilt('proof') === FALSE) {
					return TRUE;
				}

				return CashflowLib::exists($this['proof'], $eCashflow) === FALSE;

			});

	}

}
?>
