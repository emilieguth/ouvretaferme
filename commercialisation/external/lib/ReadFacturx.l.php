<?php
namespace external;

/**
 * La lecture d'une vente importée depuis le Factur-X de son PDF (R-46b) : ce que la facture dit
 * d'elle-même vaut mieux que ce que la lecture en relèverait (`ReaderLib`), et ne coûte aucun appel.
 *
 * Le relevé rendu a la forme exacte de celui de la lecture (`ReaderLib`), pour que `ReadLib::write()`
 * l'écrive sans savoir d'où il vient : mêmes refus (avoir, acompte, achat), même question sur
 * l'émetteur, mêmes lignes « Divers » quand la facture n'imprime aucun article.
 */
class ReadFacturxLib {

	// La pièce, que d'autres logiciels écrivent et que OTF n'écrit pas (il écrit C62)
	const PIECE_CODES = ['H87', 'XPP'];

	/**
	 * Le relevé du Factur-X que porte le PDF, ou NULL pour le lire comme un autre PDF : aucun XML, un XML
	 * qui n'est pas une facture CII, ou une facture dans une autre devise que l'euro, que la vente
	 * importée ne sait pas convertir.
	 *
	 * Seule l'extraction du XML est attrapée, comme pour un justificatif (`proof\ReadLib`) : un PDF
	 * dont l'outil ne tire rien part à la lecture. Une erreur dans la conversion qui suit lève,
	 * pour ne pas retomber sur la lecture, facturée, sans que personne la voie.
	 */
	public static function read(string $pdf, \Collection $cUnit, \Closure $facturx): ?array {

		try {
			$xml = $facturx($pdf);
		} catch(\Throwable) {
			return NULL;
		}

		if($xml === NULL) {
			return NULL;
		}

		$cii = \invoicing\CiiReadLib::read($xml);

		if($cii === NULL or ($cii['currency'] !== NULL and $cii['currency'] !== 'EUR')) {
			return NULL;
		}

		return [
			'type' => 'facture',
			'conversation' => FALSE,
			'depot_vente' => FALSE,
			'releve_ventes' => FALSE,
			'nature' => self::getNature($cii),
			'balance' => NULL,
			'rapport' => NULL,
			'numero' => $cii['number'],
			'logiciel' => NULL,
			'date_document' => $cii['date'],
			'date_livraison' => $cii['deliveryDate'],
			'date_phrase' => NULL,
			'date_echeance' => $cii['dueDate'],
			'base' => 'ht',
			'total' => $cii['amount'],
			'tva' => ($cii['vatByRate'] === NULL) ? NULL : round(array_sum(array_column($cii['vatByRate'], 'amount')), 2),
			'tva_par_taux' => array_map(fn(array $rate) => [
				'taux' => $rate['rate'],
				'base' => $rate['base'],
				'tva' => $rate['amount'],
			], $cii['vatByRate'] ?? []),
			'especes' => NULL,
			'hors_especes' => NULL,
			'tickets' => NULL,
			'tickets_vendeurs' => [],
			'commission' => NULL,
			'acquittee' => ($cii['duePayable'] === NULL) ? NULL : ($cii['duePayable'] === 0.0),
			'cloture' => NULL,
			'emetteur' => self::getParty([
				'name' => $cii['thirdPartyName'],
				'siren' => $cii['siren'],
				'siret' => $cii['siret'],
				'vatNumber' => $cii['vatNumber'],
				'address' => $cii['address'],
				'postcode' => $cii['postcode'],
				'city' => $cii['city'],
				'email' => $cii['email'],
			]),
			'client' => ($cii['buyer'] === NULL) ? NULL : self::getParty($cii['buyer']),
			'articles' => array_merge(
				array_map(fn(array $line) => self::getArticle($line, $cUnit), $cii['lines']),
				array_map(fn(array $allowance) => self::getArticleAllowance($allowance), $cii['allowances'])
			),
		];

	}

	/**
	 * La nature, comme `CiiReadLib` signe ses montants : un avoir se dit par son type ou par un total
	 * négatif, un acompte par son type. Une facture rectificative (384) se lit en vente, comme sur une
	 * photo : rien ne la rapproche de la facture qu'elle corrige.
	 */
	private static function getNature(array $cii): string {

		if(\invoicing\InvoicingLib::isCreditNoteType($cii['type']) or ($cii['amount'] !== NULL and $cii['amount'] < 0)) {
			return 'avoir';
		}

		if(\invoicing\InvoicingLib::isDepositType($cii['type'])) {
			return 'acompte';
		}

		return 'vente';

	}

	/**
	 * Une partie au format que rend la lecture. Le SIRET entier passe dans `siren`, d'où `ReadLib::getParty()`
	 * tire le SIREN et garde le SIRET quand il a ses 14 chiffres.
	 */
	private static function getParty(array $party): array {

		return [
			'nom' => $party['name'],
			'siren' => $party['siret'] ?? $party['siren'],
			'tva' => $party['vatNumber'],
			'adresse' => $party['address'],
			'code_postal' => $party['postcode'],
			'ville' => $party['city'],
			'email' => $party['email'],
		];

	}

	/**
	 * Une ligne de la facture, hors taxes. Son unité se lit par le code UN/ECE qu'écrit
	 * `UblBuilderLib::getUnitCode()`, dans l'autre sens : le nom que la structure donne à cette unité
	 * est ce que `ReadLib::getUnit()` reconnaît. Un code qu'aucune unité de la structure ne porte reste
	 * imprimé sur la ligne, sans unité (R-55b).
	 *
	 * C62 dit « un » sans dire lequel : OTF l'écrit pour l'unité, la pièce et un article sans unité, et
	 * les autres logiciels de même. La ligne reste sans unité, et le produit associé lui donne la sienne
	 * comme à un ticket qui n'imprime pas d'unité (arbitrage du 22/10).
	 */
	private static function getArticle(array $line, \Collection $cUnit): array {

		return self::getArticleEmpty() + [
			'numero' => $line['reference'] ?? '',
			'libelle' => $line['name'] ?? '',
			'quantite' => $line['quantity'],
			'unite' => self::getUnit($line['unitCode'], $cUnit),
			'montant' => $line['amount'],
			'taux' => $line['vatRate'],
		];

	}

	/**
	 * Une remise ou des frais de l'en-tête, en article comme la lecture les relève au pied d'une facture :
	 * une remise a un montant négatif, et son taux la ventile avec les lignes de ce taux. Elle compte
	 * pour une, comme une ligne de la vente qui n'a pas d'autre quantité.
	 */
	private static function getArticleAllowance(array $allowance): array {

		return self::getArticleEmpty() + [
			'numero' => '',
			'libelle' => $allowance['reason'] ?? '',
			'quantite' => 1,
			'unite' => NULL,
			'montant' => $allowance['amount'],
			'taux' => $allowance['vatRate'],
		];

	}

	// La TVA d'une ligne se calcule depuis son taux (`ReadLib::fillVat()`), le reste n'a pas de sens sur une facture
	private static function getArticleEmpty(): array {

		return [
			'pieces' => NULL,
			'poids' => NULL,
			'passages' => NULL,
			'montant_ht' => NULL,
			'tva' => NULL,
			'conditionnement' => NULL,
			'contenu' => NULL,
			'photo' => NULL,
		];

	}

	private static function getUnit(?string $code, \Collection $cUnit): ?string {

		if($code === NULL or $code === 'C62') {
			return NULL;
		}

		$fqn = in_array($code, self::PIECE_CODES, TRUE) ? 'one' : \invoicing\UblBuilderLib::getUnitFqn($code);
		$eUnit = ($fqn === NULL) ? NULL : $cUnit->find(fn(\product\Unit $eUnit) => $eUnit['fqn'] === $fqn)->first();

		return ($eUnit === NULL) ? $code : $eUnit['singular'];

	}

}
?>
