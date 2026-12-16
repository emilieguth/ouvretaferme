<?php
namespace loan;

class RealignmentLib extends RealignmentCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['date', 'capital', 'rate', 'dues'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return self::getPropertiesCreate();
	}

	/**
	 * Ce que le formulaire propose à la date du recalage : le taux qui court et le nombre d'échéances qui restent
	 * ce jour-là, sur le tableau des autres recalages. Reposté tel quel, ni l'un ni l'autre ne s'enregistre.
	 * Le capital restant dû de ce tableau, `remaining`, ne se propose pas : c'est celui de la banque qu'on
	 * saisit, et le formulaire montre l'autre à côté pour les comparer.
	 */
	public static function getProposal(Realignment $e): array {

		$e->expects(['loan', 'date']);

		$cRealignment = $e->getOthers();

		$table = ScheduleLib::computeTable($e['loan'], $cRealignment);

		return [
			'rate' => ScheduleLib::getRateAt($e['loan'], $cRealignment, $e['date']),
			'dues' => ScheduleLib::countDuesAfter($table, $e['date']),
			'remaining' => ScheduleLib::getRemainingAt($e['loan'], $table, $e['date']),
		];

	}

	/**
	 * L'échéance du tableau recalé, sous le nombre d'échéances restantes : la première après la date qui
	 * amortit le capital, la dernière date, et si un différé court encore après la date. Le taux et le
	 * nombre d'échéances valent NULL quand ils restent ceux qui courent (`Realignment::properties()`). Rien
	 * tant que le capital restant dû n'est pas saisi.
	 */
	public static function getPayment(Realignment $e): array {

		$e->expects(['loan', 'date', 'capital', 'rate', 'dues']);

		if($e['capital'] === NULL) {
			return [];
		}

		$cRealignment = $e->getOthers();
		$cRealignment[] = new Realignment([
			'date' => $e['date'],
			'capital' => $e['capital'],
			'rate' => $e['rate'],
			'dues' => $e['dues'],
		]);

		$rows = array_values(array_filter(
			ScheduleLib::computeTable($e['loan'], $cRealignment),
			fn(array $row) => ($row['date'] > $e['date'] and $row['settlement'] === FALSE)
		));

		$rowsAmortized = array_values(array_filter($rows, fn(array $row) => ($row['deferral'] === FALSE)));

		if($rowsAmortized === []) {
			return [];
		}

		return [
			'method' => $e['loan']['method'],
			'payment' => $rowsAmortized[0]['total'],
			'lastDueAt' => $rows[array_key_last($rows)]['date'],
			'isDeferral' => (count($rowsAmortized) < count($rows)),
		];

	}

	/**
	 * Un recalage saisi depuis le nouveau tableau de la banque garde sa lecture, et avec elle son fichier,
	 * qui rejoint les justificatifs quand la structure les tient (`ReadingLib::storeProof()`). `eReading` est
	 * posé par la page qui l'a relu, et vide pour un recalage saisi à la main. Une lecture prise entre-temps
	 * depuis un autre onglet, ou dont l'emprunt est parti, laisse le recalage sans document.
	 */
	public static function create(Realignment $e): void {

		$e['eReading'] ??= new Reading();

		Realignment::model()->beginTransaction();

			self::lockDate($e);

			$attached = (
				$e['eReading']->notEmpty() and
				ReadingLib::attach($e['eReading'], $e['loan'])
			);

			$e['reading'] = $attached ? $e['eReading'] : new Reading();

			parent::create($e);

			if($attached) {
				ReadingLib::storeProof($e['eReading']);
			}

		Realignment::model()->commit();

		\media\LoanDocumentLib::deleteFiles();

	}

	public static function update(Realignment $e, array $properties): void {

		Realignment::model()->beginTransaction();

			self::lockDate($e);

			parent::update($e, $properties);

		Realignment::model()->commit();

	}

	/**
	 * L'étape `date.taken` juge sur l'instantané de la page : deux envois simultanés la passeraient tous les
	 * deux. C'est le verrou posé sur l'emprunt qui sérialise les écritures de ses recalages : le second envoi
	 * attend la validation du premier, puis relit la date dans sa transaction et trouve le recalage écrit.
	 */
	private static function lockDate(Realignment $e): void {

		Loan::model()
			->select('id')
			->whereId($e['loan'])
			->getForUpdate();

		$taken = Realignment::model()
			->whereLoan($e['loan'])
			->whereDate($e['date'])
			->whereId('!=', $e['id'], if: $e['id'] !== NULL)
			->exists();

		if($taken) {

			Realignment::model()->rollBack();

			throw new \FailAction('loan\Realignment::date.taken');

		}

	}

	/**
	 * Un recalage part avec sa lecture, dont le fichier quitte le disque une fois la transaction validée
	 * (`ReadingLib::delete()`). Un document passé aux justificatifs y reste.
	 */
	public static function delete(Realignment $e): void {

		$e->expects(['id', 'reading']);

		Realignment::model()->beginTransaction();

			parent::delete($e);

			if($e['reading']->notEmpty()) {
				ReadingLib::delete($e['reading']);
			}

		Realignment::model()->commit();

		\media\LoanDocumentLib::deleteFiles();

	}

	public static function deleteByLoan(Loan $eLoan): void {

		$cRealignment = Realignment::model()
			->select(['id', 'reading'])
			->whereLoan($eLoan)
			->getCollection();

		foreach($cRealignment as $eRealignment) {
			self::delete($eRealignment);
		}

	}

}
?>
