<?php
namespace proof;

/**
 * G2-7 : la page Justificatifs suit chaque fichier déposé, sans attendre « Terminé ». Le dépôt dit ce
 * que la page montre, la page 1 de « Nouveaux » sans recherche (`list`) et l'onglet ouvert sans recherche
 * (`tabs`), et ce Lib choisit ce que la réponse change : la seule ligne du justificatif à sa place, ou
 * la liste entière quand une ligne seule ne suffit pas à rendre ce qu'un rechargement rendrait. Les
 * onglets se recomptent dans la page, sous la recherche de la liste (`$prepareList`). La liste se range
 * par jour de dépôt : compléter un justificatif ne déplace pas sa ligne.
 */
class DepositLib {

	/** La durée pendant laquelle un justificatif retiré par son auteur est un dépôt annulé. */
	const CANCEL_MINUTES = 30;

	/**
	 * La place de la ligne d'un justificatif neuf dans la page 1 de « Nouveaux », par rapport à la
	 * ligne `eProof` : avant la ligne suivante quand elle est du même jour (`before`), après la
	 * précédente quand c'est elle (`after`), sinon sous un intertitre de jour neuf (`title`), après le
	 * groupe de la précédente, ou en tête quand `eProof` est vide.
	 *
	 * NULL quand la liste entière change : au-delà d'une page, la ligne poussée hors de la page peut
	 * emporter son intertitre et faire paraître la pagination.
	 */
	public static function getPosition(Proof $eProof): ?array {

		$cProof = ProofLib::getByTab('todo', 0, ProofLib::getSearch(''));

		if($cProof->getFound() > ProofSetting::PROOFS_PER_PAGE or $cProof->offsetExists($eProof['id']) === FALSE) {
			return NULL;
		}

		$ids = $cProof->getIds();
		$position = array_search($eProof['id'], $ids, TRUE);

		$day = $cProof[$eProof['id']]->getDepositDay();

		$eProofPrevious = ($position > 0) ? $cProof[$ids[$position - 1]] : new Proof();
		$eProofNext = ($position < count($ids) - 1) ? $cProof[$ids[$position + 1]] : new Proof();

		if($eProofNext->notEmpty() and $eProofNext->getDepositDay() === $day) {
			return ['mode' => 'before', 'eProof' => $eProofNext];
		}

		if($eProofPrevious->notEmpty() and $eProofPrevious->getDepositDay() === $day) {
			return ['mode' => 'after', 'eProof' => $eProofPrevious];
		}

		return ['mode' => 'title', 'eProof' => $eProofPrevious];

	}

	/** La page 1 de « Nouveaux », telle que la page Justificatifs la rend. */
	public static function getList(\Collection $cFolder, array $waitingProof): \Collection {

		$search = ProofLib::getSearch('');

		$cProof = ProofLib::getByTab('todo', 0, $search);
		ProofLib::fillList($cProof, $search, $cFolder, $waitingProof);

		return $cProof;

	}

	/** Le justificatif tel que sa ligne le rend sous la recherche `$search`, qui porte son extrait. */
	public static function getRow(Proof $eProof, \Search $search, array $waitingProof): Proof {

		$eProof = Proof::model()
			->select(Proof::getSelection())
			->whereId($eProof)
			->get();

		ProofLib::fillList(new \Collection([$eProof['id'] => $eProof]), $search, FolderLib::getAll(), $waitingProof);

		return $eProof;

	}

	/**
	 * Parmi les justificatifs `$ids` que la liste montre en lecture, ceux dont la lecture est finie, lue
	 * ou illisible. Les autres attendent la prochaine question. Leur ligne se complète chez l'appelant
	 * (`ProofLib::fillList()`), qui ne lit la répartition des rapprochements que s'il en reste.
	 */
	public static function getReadByIds(array $ids): \Collection {

		$cProof = Proof::model()
			->select(Proof::getSelection())
			->whereId('IN', $ids)
			->getCollection(index: 'id')
			->find(fn(Proof $eProof) => $eProof->isReading() === FALSE);

		return $cProof;

	}

	/**
	 * Les dépôts de `$eUser` que « Mes justificatifs » montre à la page `$page`, les derniers en tête,
	 * sans ceux de la corbeille (DM-10), ou parmi eux ceux dont les ids sont `$ids`. La borne d'auteur se
	 * pose en SQL : les ids viennent de la requête, et ne désignent rien d'autre que ses propres dépôts.
	 * La page a la taille de celle de la comptabilité (`ProofSetting::PROOFS_PER_PAGE`).
	 */
	public static function getByDepositor(\user\User $eUser, int $page = 0, array $ids = []): \Collection {

		$cProof = Proof::model()
			->select(Proof::getDepositSelection())
			->whereCreatedBy($eUser)
			->whereStatus('!=', Proof::DELETED)
			->whereId('IN', $ids, if: $ids !== [])
			->sort([
				'createdAt' => SORT_DESC,
				'id' => SORT_DESC
			])
			->option('count')
			->getCollection($page * ProofSetting::PROOFS_PER_PAGE, ProofSetting::PROOFS_PER_PAGE, index: 'id');

		ProofLib::fillDocumented($cProof);

		return $cProof;

	}

	/**
	 * Le nombre de dépôts de `$eUser` hors corbeille, ceux du mois `$month` (`AAAA-MM`) seulement quand
	 * il est donné : un retrait dit ainsi si la liste ou le titre de son mois se vident, quelle que soit
	 * la page où il a eu lieu.
	 */
	public static function countByDepositor(\user\User $eUser, ?string $month = NULL): int {

		return Proof::model()
			->whereCreatedBy($eUser)
			->whereStatus('!=', Proof::DELETED)
			->whereCreatedAt('LIKE', $month.'-%', if: $month !== NULL)
			->count();

	}

	/**
	 * Un justificatif que son auteur retire du panneau de dépôt dans les `CANCEL_MINUTES` minutes de
	 * son dépôt, encore à rattacher et rattaché à rien, est un dépôt annulé : il disparaît sans
	 * corbeille (G2-7, suite 2, et G3-8). Le serveur en décide sur ce que la base porte : l'origine
	 * déclarée par la requête se forge, elle ne fait donc que restreindre, et ne fait jamais sauter le
	 * filet de la corbeille sur un autre justificatif. Sans utilisateur connecté, personne n'annule de
	 * dépôt.
	 */
	public static function isCancelled(Proof $eProof): bool {

		$eUser = \user\ConnectionLib::getOnline();

		if($eUser->empty()) {
			return FALSE;
		}

		return self::applyCancelled(new ProofModel(), $eUser)
			->whereId($eProof)
			->exists();

	}

	/** « Encore à rattacher et rattaché à rien » est l'onglet « Nouveaux », lu par `ProofLib::applyTab()`. */
	private static function applyCancelled(ProofModel $mProof, \user\User $eUser): ProofModel {

		return ProofLib::applyTab($mProof, 'todo')
			->whereCreatedBy($eUser)
			->whereCreatedAt('>', date('Y-m-d H:i:s', \Clock::shift('-'.self::CANCEL_MINUTES.' minutes')));

	}

}
?>
