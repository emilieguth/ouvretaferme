<?php
namespace cash;

/**
 * Ce que le cahier carte laisse aux cahiers reliés (`SuggestionLib::getAwaitingForSale()`) : une pile par
 * cahier relié, sous celle des opérations à importer, et sa conséquence dans la carte de clôture.
 *
 * Rien ne se décide depuis le cahier carte : la ligne dit ce qui la retient, et la décision se prend dans
 * la file du cahier relié. Forme validée le 25/09/2026.
 */
class AwaitingUi {

	public static function getStacks(Register $eRegister): string {

		$h = '';

		foreach($eRegister['cRegisterAwaiting'] as $eRegisterAwaiting) {
			$h .= self::getStack($eRegister, $eRegisterAwaiting);
		}

		return $h;

	}

	protected static function getStack(Register $eRegister, Register $eRegisterAwaiting): string {

		$cSuggestion = $eRegisterAwaiting['cSuggestionAwaiting'];

		$label = p("{value} vente par carte a peut-être été encaissée sur {where}", "{value} ventes par carte ont peut-être été encaissées sur {where}", $cSuggestion->count(), ['where' => self::getWhere($eRegisterAwaiting)]);

		$body = self::getList($eRegister, $eRegisterAwaiting);

		return HeaderUi::getSummaryStack('awaiting', 'hourglass-split', $label, $cSuggestion->count(), $body, anchor: 'cash-stack-awaiting-'.$eRegisterAwaiting['id']);

	}

	protected static function getWhere(Register $eRegisterAwaiting): string {

		return match($eRegisterAwaiting->getPartner()) {
			Import::STRIPE => s("votre compte Stripe"),
			Import::SUMUP => s("votre SumUp"),
		};

	}

	protected static function getList(Register $eRegister, Register $eRegisterAwaiting): string {

		$partner = TransactionUi::getPartnerName($eRegisterAwaiting->getPartner());

		$h = '<div class="text-end mb-1">';
			$h .= '<a href="'.\structure\StructureUi::urlCash($eRegisterAwaiting).'&panel=todo" class="btn btn-outline-primary">'.s("Voir la file {partner}", ['partner' => $partner]).'</a>';
		$h .= '</div>';

		$h .= CashUi::suggestionTable($eRegister, $eRegisterAwaiting['cSuggestionAwaiting'], 'awaiting', fn($eSuggestion) => '<span class="color-muted">'.self::getReason($partner, $eSuggestion).'</span>');

		return $h;

	}

	/**
	 * Un total de marché compte ses ventes de caisse retenues, une vente seule nomme la transaction qui lui fait
	 * face, et une vente que rien ne retient encore attend l'import qui couvrira son jour.
	 */
	protected static function getReason(string $partner, \Element $eSuggestion): string {

		if($eSuggestion['salesAwaiting'] > 0) {
			return p("Si la vente de ce marché qui attend une transaction {partner} n'est pas rapprochée, elle entrera dans ce cahier avec le marché.", "Si les {value} ventes de ce marché qui attendent une transaction {partner} ne sont pas rapprochées, elles entreront dans ce cahier avec le marché.", $eSuggestion['salesAwaiting'], ['partner' => $partner]);
		}

		$cTransaction = $eSuggestion['cTransactionAwaiting'];

		if($cTransaction->empty()) {
			return s("Si cette opération n'est pas rapprochée lors de l'import {partner} qui couvrira le {date}, elle entrera dans ce cahier.", ['partner' => $partner, 'date' => \util\DateUi::numeric($eSuggestion['date'], \util\DateUi::DAY_MONTH)]);
		}

		if($cTransaction->count() > 1) {

			if($eSuggestion['transactionsFrom'] === $eSuggestion['transactionsTo']) {
				return s("Si cette opération n'est rapprochée d'aucune des {value} transactions {partner} du {date}, elle entrera dans ce cahier.", ['value' => $cTransaction->count(), 'partner' => $partner, 'date' => \util\DateUi::numeric($eSuggestion['transactionsFrom'], \util\DateUi::DAY_MONTH)]);
			}

			return s("Si cette opération n'est rapprochée d'aucune des {value} transactions {partner} du {from} au {to}, elle entrera dans ce cahier.", [
				'value' => $cTransaction->count(),
				'partner' => $partner,
				'from' => \util\DateUi::numeric($eSuggestion['transactionsFrom'], \util\DateUi::DAY_MONTH),
				'to' => \util\DateUi::numeric($eSuggestion['transactionsTo'], \util\DateUi::DAY_MONTH),
			]);

		}

		$eTransaction = $cTransaction->first();

		return s("Si cette opération n'est pas rapprochée de la transaction {partner} de {amount} du {date} à {time}, elle entrera dans ce cahier.", [
			'partner' => $partner,
			'date' => \util\DateUi::numeric($eTransaction['date'], \util\DateUi::DAY_MONTH),
			'time' => \util\DateUi::numeric($eTransaction['date'], \util\DateUi::TIME_HOUR_MINUTE),
			'amount' => \util\TextUi::money(abs($eTransaction['amount'])),
		]);

	}

	/**
	 * La conséquence de la clôture, une par cahier relié qui retient des opérations de la période. Elle avertit
	 * sans refuser : le rapprochement peut ne jamais venir, et le cahier carte ne doit pas rester fermé pour autant.
	 */
	public static function getClosings(Register $eRegister, string $closeDate): array {

		$consequences = [];

		foreach($eRegister['cRegisterAwaiting'] as $eRegisterAwaiting) {

			if($eRegisterAwaiting['untilClose'] === 0) {
				continue;
			}

			$consequences[] = [
				'icon' => 'hourglass-split',
				'text' => p(
					"<b>Une vente par carte de cette période</b> a peut-être été encaissée sur {where}. Si elle n'y est pas rapprochée, elle entrera dans le cahier après le {date} et non à sa date.",
					"<b>{value} ventes par carte de cette période</b> ont peut-être été encaissées sur {where}. Si elles n'y sont pas rapprochées, elles entreront dans le cahier après le {date} et non à leur date.",
					$eRegisterAwaiting['untilClose'],
					['where' => self::getWhere($eRegisterAwaiting), 'date' => '<b>'.\util\DateUi::textual($closeDate).'</b>']
				)
			];

		}

		return $consequences;

	}

}
?>
