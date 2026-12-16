<?php
namespace amap;

/**
 * La place proposée à un adhérent de la liste d'attente : son échéance, telle que la carte, l'onglet
 * du contrat et l'e-mail la disent, et l'e-mail lui-même.
 */
class ContractWaitingUi {

	/**
	 * Sous « À traiter » de l'accueil d'AMAP du producteur, une carte par contrat où une place s'est
	 * libérée pendant que quelqu'un attend (`ContractWaitingLib::getPlacesToOffer()`). Le geste mène à
	 * l'onglet de la liste, où il choisit à qui la proposer, comme le bureau depuis son tableau de bord
	 * (`DashboardUi::getPlaces()`), dans les mêmes mots.
	 */
	public function getPlacesToOffer(\structure\Structure $eStructureProducer, Producer $eProducer, array $places): string {

		$h = '';

		foreach($places as $contract) {

			$eContract = new Contract([
				'id' => $contract['id'],
				'producer' => $eProducer
			]);

			$details = [
				($contract['placeFreeFrom'] === NULL)
					? p("{value} distribution à venir.", "{value} distributions à venir.", $contract['distributions'])
					: p("{value} distribution à partir du {date}.", "{value} distributions à partir du {date}.", $contract['distributions'], ['date' => self::getDay($contract['placeFreeFrom'])]),
				p("{value} personne en liste d'attente.", "{value} personnes en liste d'attente.", $contract['listed'])
			];

			$h .= '<div class="util-deck util-deck-accent-todo mb-2">';

				$h .= \main\DesignUi::getDeckHead('door-open', 'commercialisation', p("Une place à proposer sur {contract}", "{value} places à proposer sur {contract}", $contract['offerable'], ['contract' => encode($contract['name'])]), implode(' ', $details));

				$h .= '<div class="util-deck-band util-deck-band-doors util-deck-band-doors-1">';
					$h .= '<a href="'.ContractUi::urlContract($eStructureProducer, $eContract, 'attente').'" class="btn btn-sm btn-commercialisation-light">'.\Asset::icon('envelope').' '.s("Proposer à la liste d'attente").'</a>';
				$h .= '</div>';

			$h .= '</div>';

		}

		return $h;

	}

	/** « 1re », « 2e » : la place dans la liste, la même sur la carte de l'adhérent et dans l'onglet. */
	public static function getRank(ContractWaiting $eContractWaiting): string {
		return p("{value}<sup>re</sup>", "{value}<sup>e</sup>", $eContractWaiting['rank']);
	}

	/** « jeudi 22/10/2026 », le dernier jour où la place se prend. */
	public static function getOfferedUntil(ContractWaiting $eContractWaiting): string {
		return self::getDay($eContractWaiting['offeredUntil']);
	}

	/** La même échéance, reçue en scalaire par l'accueil du bureau. */
	public static function getDay(string $date): string {

		return lcfirst(\util\DateUi::getDayName((int)date('N', strtotime($date)))).' '.\util\DateUi::numeric($date, \util\DateUi::DATE);

	}

	/**
	 * L'adhérent apprend qu'une place l'attend. Le lien mène à « Mes contrats », où la carte porte les
	 * deux réponses, et non au seul formulaire de souscription : refuser est aussi une réponse.
	 *
	 * `$placeFreeFrom` dit, quand une résiliée garde encore la place, la date à partir de laquelle elle
	 * est libre (`SubscriptionLib::getPlaceFreeFrom()`) : la souscription commencera là.
	 */
	public static function getOfferMail(ContractWaiting $eContractWaiting, ?string $placeFreeFrom): array {

		$eContract = $eContractWaiting['contract'];
		$eStructureAmap = $eContract['producer']['amap'];

		$intro = s("Bonjour,");
		$text = s("Une place est libre sur le contrat « {contract} » de {producer}, et {amap} vous la propose. Vous avez jusqu'au {date} pour la prendre. Sans réponse de votre part d'ici là, vous sortez de la liste d'attente et la place redevient libre.", [
			'contract' => encode($eContract['name']),
			'producer' => encode($eContract['producer']['producer']['name']),
			'amap' => encode($eStructureAmap['name']),
			'date' => self::getOfferedUntil($eContractWaiting)
		]);

		if($placeFreeFrom !== NULL) {
			$text .= ' '.s("La place est libre à partir du {value}, et votre souscription commencera à cette date.", self::getDay($placeFreeFrom));
		}

		$url = \Lime::getUrl().SubscriptionUi::urlContracts($eStructureAmap);

		$rows = \main\MailStructureUi::getText($intro);
		$rows .= \main\MailStructureUi::getText($text);
		$rows .= \main\MailStructureUi::getAction(s("Voir la place proposée"), $url);

		return \main\MailStructureUi::formatRows($eStructureAmap, s("Une place est libre pour vous sur « {value} »", $eContract['name']), $intro."\n\n".$text."\n\n".$url, $rows);

	}

	/**
	 * Au producteur et aux référents de son rattachement (`ContractWaitingLib::notifyPlace()`) : une
	 * place s'est libérée et la liste attend. Le lien mène à l'onglet Liste d'attente du contrat, du
	 * côté du rattachement de celui qui lit (`$eStructureView`).
	 */
	public static function getPlaceMail(\structure\Structure $eStructureView, Contract $eContract, int $waitings): array {

		$eStructureAmap = $eContract['producer']['amap'];

		$intro = s("Bonjour,");
		$text = p(
			"Une place est libre sur le contrat « {contract} » dans {amap}, et {value} personne attend sur la liste d'attente. Vous pouvez lui proposer la place.",
			"Une place est libre sur le contrat « {contract} » dans {amap}, et {value} personnes attendent sur la liste d'attente. Vous pouvez proposer la place à l'une d'elles.",
			$waitings,
			[
				'contract' => encode($eContract['name']),
				'amap' => encode($eStructureAmap['name'])
			]
		);

		$url = \Lime::getUrl().ContractUi::urlContract($eStructureView, $eContract, 'attente');

		$rows = \main\MailStructureUi::getText($intro);
		$rows .= \main\MailStructureUi::getText($text);
		$rows .= \main\MailStructureUi::getAction(s("Proposer à la liste d'attente"), $url);

		return \main\MailStructureUi::formatRows($eStructureAmap, s("Une place est libre sur « {value} »", $eContract['name']), $intro."\n\n".\main\MailStructureUi::toText($text)."\n\n".$url, $rows);

	}

}
?>
