<?php
namespace law;

/**
 * Le registre des textes de droit dont le code dépend, et la version de chacun qu'on a lue.
 *
 * Chaque citation du dépôt (`CitationLib`) y a son entrée, et chaque entrée est citée quelque part :
 * `ReferenceSentinel` le vérifie dans les deux sens. Une entrée porte :
 *  - `version` : la version lue, l'identifiant `LEGIARTI…` d'un article de code, la date de début
 *    de validité d'un BOI ; absente d'un texte du Journal officiel, qui ne change pas une fois publié ;
 *  - `next` : facultatif, l'identifiant `LEGIARTI…` d'une version votée mais pas encore en vigueur,
 *    quand le code a déjà été relu contre elle ; la veille cesse alors de l'annoncer ;
 *  - `repealedAt` : facultatif, la date de fin d'une version dont l'abrogation est votée (`2222-02-22`
 *    quand Légifrance n'en connaît pas la date), quand ce qu'elle change pour le code a été relu ou
 *    porté au chantier qui l'a écrit ; la veille cesse alors de l'annoncer, et l'annonce de nouveau si
 *    Légifrance date la fin autrement ;
 *  - `replacedBy` et `replacedAt` : facultatifs et ensemble, les articles qui reprennent la règle citée
 *    et le jour où le code doit les citer à la place, indépendant de la fin de l'ancien article, que
 *    Légifrance peut ne pas dater. La veille n'annonce plus l'abrogation de l'ancien article, et passé
 *    ce jour `ReferenceSentinel` refuse la citation, sans attendre qu'une session la reprenne : le
 *    texte de la TVA passe du CGI au CIBS le 2027-01-01 (art. 49 de l'ordonnance n° 2025-1247,
 *    modifié par l'ordonnance n° 2026-671), une mention de facture le 2028-07-01 (art. 46, II, de la
 *    même ordonnance) ;
 *  - `checkedAt` : le jour où le code a été relu contre cette version, NULL tant qu'il ne l'a pas été.
 *    Les entrées posées à l'inventaire du 2026-10-03 portent la version alors en vigueur, ou pour un
 *    BOI cité avec sa date celle de la citation, sans relecture : NULL ;
 *  - `article` à la place des deux, quand la forme citée n'est pas un numéro d'article mais un
 *    paragraphe ou une variante d'écriture (`CGI 283-1` pour le 1 de l'article 283) : l'entrée
 *    renvoie à celle de l'article, qui porte la version ;
 *  - `transcribed` à la place des deux, pour un article que le code ne cite que parce qu'il recopie
 *    le libellé d'un formulaire de la DGFiP, et qui peut être abrogé sans que le code ait à changer :
 *    c'est le millésime du formulaire qui se suit, pas le texte.
 *
 * Un identifiant `LEGIARTI…` cité tel quel dans le code (un lien vers Légifrance) est sa propre
 * version : l'entrée ne porte que `checkedAt`. Elle porte aussi `historical` quand le code cite cette
 * version parce qu'il l'applique à une période passée, comme les montants d'une année d'exercice
 * révolue : une version de Légifrance ne change jamais, et celle qui la suit se suit par l'entrée de
 * l'article, donc la veille ne l'annonce pas comme modifiée.
 */
class ReferenceLib {

	const LEGIFRANCE = 'legifrance';
	const BOFIP = 'bofip';
	const JORF = 'jorf';

	/**
	 * Les articles du plan comptable général (règlement ANC n° 2014-03) et des autres règlements de
	 * l'ANC (`ANC 2020-04 121-2`) : l'API Légifrance ne les sert pas article par article. Leur version
	 * est la date de publication au Journal officiel du dernier arrêté d'homologation lu, la version
	 * consolidée de l'ANC au 1er janvier 2026 couvrant tout ce qui est publié jusqu'au 27 décembre
	 * 2025. La veille signale chaque arrêté publié depuis qui touche le règlement de l'entrée,
	 * même quand il ne s'applique qu'à un exercice futur.
	 */
	const ANC = 'anc';

	const REFERENCES = [
		'ANC 2018-06 131-2' => ['version' => '2026-09-03', 'checkedAt' => '2026-12-16'],
		'ANC 2018-06 320-2' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-20'],
		'ANC 2018-06 333-2' => ['version' => '2026-09-03', 'checkedAt' => '2026-12-16'],
		'ANC 2018-06 422-1' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-20'],
		'ANC 2020-04 121-2' => ['version' => '2025-12-27', 'checkedAt' => '2026-10-08'],
		'ANC 2020-04 131-1' => ['version' => '2025-12-27', 'checkedAt' => '2026-10-08'],
		'ANC 2022-06 1' => ['version' => '2025-12-27', 'checkedAt' => '2026-10-26'],
		'ANC 2022-06 1121-1' => ['version' => '2025-12-27', 'checkedAt' => '2026-11-02'],
		'BOI-ANNX-000484' => ['version' => '2025-08-13', 'checkedAt' => '2026-11-11'],
		'BOI-BA-BASE-15-10' => ['version' => '2026-08-19', 'checkedAt' => '2026-11-14'],
		'BOI-BA-BASE-15-20' => ['version' => '2016-09-07', 'checkedAt' => '2026-11-14'],
		'BOI-BA-BASE-20-10-10' => ['version' => '2021-05-12', 'checkedAt' => '2026-11-02'],
		'BOI-BA-BASE-20-10-20' => ['version' => '2016-09-07', 'checkedAt' => '2026-10-20'],
		'BOI-BA-BASE-20-20-20' => ['version' => '2019-07-03', 'checkedAt' => '2026-10-19'],
		'BOI-BA-BASE-20-20-20-10' => ['version' => '2018-07-04', 'checkedAt' => '2026-11-07'],
		'BOI-BA-BASE-20-20-20-20' => ['version' => '2012-09-12', 'checkedAt' => NULL],
		'BOI-BA-BASE-20-20-20-30' => ['version' => '2019-07-03', 'checkedAt' => '2026-11-07'],
		'BOI-BA-BASE-20-20-20-40' => ['version' => '2019-07-03', 'checkedAt' => '2026-10-19'],
		'BOI-BA-BASE-20-20-30-10' => ['version' => '2016-09-07', 'checkedAt' => NULL],
		'BOI-BA-BASE-20-20-40-10' => ['version' => '2026-08-12', 'checkedAt' => NULL],
		'BOI-BA-BASE-20-30-10-10' => ['version' => '2026-08-05', 'checkedAt' => '2026-11-14'],
		'BOI-BA-BASE-20-30-10-20' => ['version' => '2017-03-01', 'checkedAt' => NULL],
		'BOI-BA-BASE-20-30-20-10' => ['version' => '2025-08-13', 'checkedAt' => NULL],
		'BOI-BA-BASE-20-30-20-20' => ['version' => '2026-04-22', 'checkedAt' => NULL],
		'BOI-BA-BASE-20-30-40-10' => ['version' => '2017-07-05', 'checkedAt' => NULL],
		'BOI-BA-BASE-20-30-50' => ['version' => '2016-09-07', 'checkedAt' => '2026-10-13'],
		'BOI-BA-BASE-30-10-30' => ['version' => '2025-07-23', 'checkedAt' => NULL],
		'BOI-BA-BASE-30-45-20' => ['version' => '2026-08-12', 'checkedAt' => NULL],
		'BOI-BA-BASE-30-45-30' => ['version' => '2026-08-12', 'checkedAt' => '2026-10-19'],
		'BOI-BA-CHAMP-10-40' => ['version' => '2022-04-06', 'checkedAt' => '2026-10-03'],
		'BOI-BA-DECLA-15' => ['version' => '2016-09-07', 'checkedAt' => '2026-11-02'],
		'BOI-BA-DECLA-20' => ['version' => '2017-06-07', 'checkedAt' => NULL],
		'BOI-BA-DECLA-30' => ['version' => '2022-06-22', 'checkedAt' => '2026-10-14'],
		'BOI-BA-REG-10-10' => ['version' => '2026-08-19', 'checkedAt' => '2026-10-14'],
		'BOI-BA-REG-10-20-10' => ['version' => '2019-05-15', 'checkedAt' => '2026-10-21'],
		'BOI-BA-REG-10-30' => ['version' => '2026-08-19', 'checkedAt' => '2026-11-14'],
		'BOI-BA-REG-10-40' => ['version' => '2026-08-19', 'checkedAt' => NULL],
		'BOI-BA-REG-30' => ['version' => '2026-08-19', 'checkedAt' => '2026-10-19'],
		'BOI-BA-REG-40-10-10' => ['version' => '2020-07-01', 'checkedAt' => '2026-11-12'],
		'BOI-BA-REG-40-20' => ['version' => '2021-05-12', 'checkedAt' => '2026-11-13'],
		'BOI-BA-RICI-20-110' => ['version' => '2026-04-08', 'checkedAt' => '2026-11-02'],
		'BOI-BA-RICI-20-40' => ['version' => '2026-06-03', 'checkedAt' => '2026-11-02'],
		'BOI-BAREME-000044' => ['version' => '2026-08-19', 'checkedAt' => '2026-10-07'],
		'BOI-BIC-AMT-10-30-20' => ['version' => '2013-09-23', 'checkedAt' => '2026-11-14'],
		'BOI-BIC-AMT-10-40-10' => ['version' => '2013-12-16', 'checkedAt' => '2026-12-01'],
		'BOI-BIC-AMT-10-40-30' => ['version' => '2013-09-23', 'checkedAt' => '2026-11-14'],
		'BOI-BIC-AMT-10-50-10' => ['version' => '2012-09-12', 'checkedAt' => '2026-12-01'],
		'BOI-BIC-AMT-10-50-30' => ['version' => '2017-08-02', 'checkedAt' => '2026-11-20'],
		'BOI-BIC-AMT-10-50-40' => ['version' => '2017-01-04', 'checkedAt' => '2026-11-14'],
		'BOI-BIC-AMT-20-10' => ['version' => '2012-09-12', 'checkedAt' => '2026-12-02'],
		'BOI-BIC-AMT-20-20-30' => ['version' => '2012-09-12', 'checkedAt' => '2026-12-02'],
		'BOI-BIC-AMT-20-40-50' => ['version' => '2019-12-18', 'checkedAt' => NULL],
		'BOI-BIC-BASE-10-20-10' => ['version' => '2021-05-12', 'checkedAt' => NULL],
		'BOI-BIC-BASE-20-10' => ['version' => '2012-12-04', 'checkedAt' => '2026-12-06'],
		'BOI-BIC-BASE-40-10' => ['version' => '2013-05-13', 'checkedAt' => '2026-12-03'],
		'BOI-BIC-CHG-10-10-30' => ['version' => '2012-09-12', 'checkedAt' => NULL],
		'BOI-BIC-CHG-20-10-10' => ['version' => '2014-10-13', 'checkedAt' => '2026-10-20'],
		'BOI-BIC-CHG-20-30-10' => ['version' => '2017-03-01', 'checkedAt' => '2026-10-20'],
		'BOI-BIC-CHG-50-40' => ['version' => '2012-09-12', 'checkedAt' => '2026-10-13'],
		'BOI-BIC-DECLA-10-10-10' => ['version' => '2026-08-19', 'checkedAt' => '2026-10-07'],
		'BOI-BIC-DECLA-10-10-20' => ['version' => '2026-08-19', 'checkedAt' => '2026-10-07'],
		'BOI-BIC-DECLA-30-10-20-40' => ['version' => '2018-07-20', 'checkedAt' => '2026-10-18'],
		'BOI-BIC-DECLA-30-70-20' => ['version' => '2025-02-12', 'checkedAt' => '2026-10-13'],
		'BOI-BIC-PDSTK-10-30-10-20' => ['version' => '2023-06-28', 'checkedAt' => NULL],
		'BOI-BIC-PDSTK-20-20-10-10' => ['version' => '2012-09-12', 'checkedAt' => '2026-11-30'],
		'BOI-BIC-PROV-40-10-10' => ['version' => '2026-08-05', 'checkedAt' => NULL],
		'BOI-BIC-PROV-40-20' => ['version' => '2015-04-01', 'checkedAt' => '2026-11-12'],
		'BOI-BIC-PROV-50' => ['version' => '2014-04-16', 'checkedAt' => '2026-10-20'],
		'BOI-BIC-PVMV-10-10-20' => ['version' => '2012-09-12', 'checkedAt' => NULL],
		'BOI-BIC-PVMV-10-20' => ['version' => '2013-01-09', 'checkedAt' => '2026-12-01'],
		'BOI-BIC-PVMV-20-10' => ['version' => '2022-11-02', 'checkedAt' => '2026-12-02'],
		'BOI-BIC-PVMV-20-30-10' => ['version' => '2016-07-06', 'checkedAt' => NULL],
		'BOI-BIC-PVMV-40-10-10-10' => ['version' => '2013-01-09', 'checkedAt' => '2026-10-19'],
		'BOI-BIC-PVMV-40-10-10-20' => ['version' => '2021-03-31', 'checkedAt' => '2026-10-19'],
		'BOI-BIC-PVMV-40-10-10-30' => ['version' => '2025-07-23', 'checkedAt' => '2026-10-19'],
		'BOI-BNC-BASE-20-10-10' => ['version' => '2016-07-06', 'checkedAt' => '2026-10-28'],
		'BOI-BNC-BASE-20-20' => ['version' => '2026-08-19', 'checkedAt' => '2026-11-01'],
		'BOI-BNC-DECLA-20-10' => ['version' => '2026-08-19', 'checkedAt' => '2026-10-07'],
		'BOI-BNC-DECLA-20-30' => ['version' => '2012-09-12', 'checkedAt' => '2026-11-04'],
		'BOI-CF-IOR-60-40-20' => ['version' => '2017-06-07', 'checkedAt' => NULL],
		'BOI-CVAE-BASE-20-10' => ['version' => '2026-04-22', 'checkedAt' => '2026-10-28'],
		'BOI-CVAE-BASE-20-20' => ['version' => '2026-04-22', 'checkedAt' => '2026-10-28'],
		'BOI-IR-PAS-20-10-20-20' => ['version' => '2025-05-07', 'checkedAt' => NULL],
		'BOI-IS-BASE-20-20-10-10' => ['version' => '2026-07-22', 'checkedAt' => '2026-10-28'],
		'BOI-IS-CHAMP-10-10' => ['version' => '2012-09-12', 'checkedAt' => NULL],
		'BOI-IS-CHAMP-40' => ['version' => '2022-11-23', 'checkedAt' => NULL],
		'BOI-IS-DECLA-20-10' => ['version' => '2020-06-10', 'checkedAt' => '2026-10-29'],
		'BOI-IS-DECLA-20-30' => ['version' => '2026-01-21', 'checkedAt' => '2026-10-29'],
		'BOI-IS-LIQ-20-10' => ['version' => '2023-06-21', 'checkedAt' => '2026-10-29'],
		'BOI-IS-LIQ-20-20' => ['version' => '2023-06-21', 'checkedAt' => '2026-10-29'],
		'BOI-LETTRE-000242' => ['version' => '2026-03-25', 'checkedAt' => '2026-10-03'],
		'BOI-RES-TVA-000253' => ['version' => '2026-10-07', 'checkedAt' => NULL],
		'BOI-RPPM-RCM-20-10-30-10' => ['version' => '2019-12-20', 'checkedAt' => NULL],
		'BOI-TCA-CAEA' => ['version' => '2012-09-12', 'checkedAt' => NULL],
		'BOI-TCA-RSAB' => ['version' => '2015-06-03', 'checkedAt' => NULL],
		'BOI-TCA-RSD' => ['version' => '2015-06-03', 'checkedAt' => NULL],
		'BOI-TVA-BASE-10-10-50' => ['version' => '2024-12-11', 'checkedAt' => '2026-10-02'],
		'BOI-TVA-BASE-10-20-50' => ['version' => '2012-09-12', 'checkedAt' => '2026-11-17'],
		'BOI-TVA-BASE-20-10' => ['version' => '2022-12-21', 'checkedAt' => NULL],
		'BOI-TVA-BASE-20-40' => ['version' => '2023-01-18', 'checkedAt' => '2026-12-15'],
		'BOI-TVA-BASE-20-50-10' => ['version' => '2012-09-12', 'checkedAt' => '2026-12-11'],
		'BOI-TVA-CHAMP-10-20-20' => ['version' => '2020-08-26', 'checkedAt' => '2026-11-17'],
		'BOI-TVA-DECLA-10-20' => ['version' => '2024-07-24', 'checkedAt' => NULL],
		'BOI-TVA-DECLA-20-20' => ['version' => '2022-02-16', 'checkedAt' => '2026-11-15'],
		'BOI-TVA-DECLA-20-20-20-10' => ['version' => '2015-06-03', 'checkedAt' => '2026-10-12'],
		'BOI-TVA-DECLA-20-20-40' => ['version' => '2022-02-16', 'checkedAt' => '2026-11-09'],
		'BOI-TVA-DECLA-20-30-10-20' => ['version' => '2017-03-01', 'checkedAt' => NULL],
		'BOI-TVA-DECLA-30-10-30' => ['version' => '2026-03-25', 'checkedAt' => '2026-10-03'],
		'BOI-TVA-DECLA-30-20-10-30' => ['version' => '2022-06-29', 'checkedAt' => NULL],
		'BOI-TVA-DECLA-30-20-20-10' => ['version' => '2013-10-18', 'checkedAt' => NULL],
		'BOI-TVA-DECLA-30-20-20-30' => ['version' => '2025-01-08', 'checkedAt' => '2026-11-03'],
		'BOI-TVA-DED-30-30-20' => ['version' => '2025-07-23', 'checkedAt' => '2026-10-03'],
		'BOI-TVA-DED-40-10-20' => ['version' => '2017-04-05', 'checkedAt' => '2026-11-24'],
		'BOI-TVA-DED-60-30' => ['version' => '2020-08-26', 'checkedAt' => '2026-11-17'],
		'BOI-TVA-DED-40-20' => ['version' => '2025-01-08', 'checkedAt' => NULL],
		'BOI-TVA-LIQ-30-10-35' => ['version' => '2022-06-29', 'checkedAt' => '2026-10-06'],
		'BOI-TVA-SECT-80-10-20-30' => ['version' => '2026-07-01', 'checkedAt' => '2026-10-06'],
		'BOI-TVA-SECT-80-30-10' => ['version' => '2022-06-29', 'checkedAt' => '2026-11-17'],
		'BOI-TVA-SECT-80-30-20-10' => ['version' => '2021-06-02', 'checkedAt' => '2026-10-13'],
		'BOI-TVA-SECT-80-30-30' => ['version' => '2012-09-12', 'checkedAt' => '2026-10-07'],
		'BOI-TVA-SECT-80-30-40' => ['version' => '2014-05-13', 'checkedAt' => NULL],
		'BOI-TVA-SECT-80-30-50-10' => ['version' => '2021-06-02', 'checkedAt' => '2026-10-19'],
		'BOI-TVA-SECT-80-30-60-10' => ['version' => '2012-09-12', 'checkedAt' => '2026-11-15'],
		'BOI-TVA-SECT-80-30-60-20' => ['version' => '2015-08-05', 'checkedAt' => '2026-10-30'],
		'BOI-TVA-SECT-80-60-10-10' => ['version' => '2012-09-12', 'checkedAt' => '2026-10-14'],
		'BOI-TVA-SECT-80-60-10-50' => ['version' => '2012-09-12', 'checkedAt' => '2026-10-06'],
		'BOI-TVA-SECT-90-20-10' => ['version' => '2021-08-13', 'checkedAt' => '2026-10-07'],
		'CCOM D123-205-1' => ['version' => 'LEGIARTI000039371651', 'checkedAt' => '2026-10-07'],
		'CCOM L123-19' => ['version' => 'LEGIARTI000030927177', 'checkedAt' => '2026-11-14'],
		'CCOM L123-22' => ['version' => 'LEGIARTI000006219327', 'checkedAt' => '2026-10-14'],
		'CCOM L123-28' => ['version' => 'LEGIARTI000019289307', 'checkedAt' => '2026-10-07'],
		'CCOM L223-21' => ['version' => 'LEGIARTI000006223124', 'checkedAt' => '2026-10-20'],
		'CCOM L223-26' => ['version' => 'LEGIARTI000048535091', 'checkedAt' => '2026-10-14'],
		'CCOM L223-42' => ['version' => 'LEGIARTI000047292166', 'checkedAt' => '2026-10-13'],
		'CCOM L225-248' => ['version' => 'LEGIARTI000047292156', 'checkedAt' => '2026-10-13'],
		'CCOM L232-10' => ['version' => 'LEGIARTI000051322888', 'checkedAt' => '2026-10-16'],
		'CCOM L526-22' => ['version' => 'LEGIARTI000049048964', 'checkedAt' => '2026-12-10'],
		'CCOM L612-1' => ['version' => 'LEGIARTI000048539508', 'checkedAt' => '2026-11-02'],
		'CCOM L821-44' => ['version' => 'LEGIARTI000048525298', 'checkedAt' => '2026-11-02'],
		'CCOM R612-1' => ['version' => 'LEGIARTI000025883370', 'checkedAt' => '2026-11-02'],
		'CGI 102 ter' => ['version' => 'LEGIARTI000054373747', 'checkedAt' => '2026-10-20'],
		'CGI 150 VI' => ['version' => 'LEGIARTI000043140066', 'checkedAt' => NULL],
		'CGI 151 septies' => ['version' => 'LEGIARTI000051216302', 'checkedAt' => '2026-10-19'],
		'CGI 151 septies A' => ['version' => 'LEGIARTI000051216315', 'checkedAt' => '2026-10-19'],
		'CGI 154 bis' => ['version' => 'LEGIARTI000047288764', 'checkedAt' => '2026-10-28'],
		'CGI 155' => ['version' => 'LEGIARTI000053544949', 'checkedAt' => '2026-11-05'],
		'CGI 1519 A' => ['transcribed' => TRUE],
		'CGI 1519 B' => ['transcribed' => TRUE],
		'CGI 1582' => ['transcribed' => TRUE],
		'CGI 1586 sexies' => ['version' => 'LEGIARTI000043048297', 'next' => 'LEGIARTI000054591243', 'checkedAt' => '2026-11-02'],
		'CGI 1590' => ['transcribed' => TRUE],
		'CGI 1594-0 G' => ['version' => 'LEGIARTI000031219381', 'next' => 'LEGIARTI000054566993', 'checkedAt' => '2026-10-19'],
		'CGI 1600-0 I' => ['version' => 'LEGIARTI000022202103', 'checkedAt' => NULL],
		'CGI 1609 novovicies' => ['version' => 'LEGIARTI000051220169', 'checkedAt' => NULL],
		'CGI 1609 sexdecies C' => ['transcribed' => TRUE],
		'CGI 1609 sexvicies' => ['transcribed' => TRUE],
		'CGI 1609 tertricies' => ['transcribed' => TRUE],
		'CGI 1609 tricies' => ['version' => 'LEGIARTI000048651382', 'checkedAt' => NULL],
		'CGI 1613 quater' => ['version' => 'LEGIARTI000051288275', 'next' => 'LEGIARTI000053188848', 'checkedAt' => '2026-11-02'],
		'CGI 1613 quater II' => ['article' => 'CGI 1613 quater'],
		'CGI 1613 ter' => ['transcribed' => TRUE],
		'CGI 1622' => ['transcribed' => TRUE],
		'CGI 1649 quater B bis' => ['version' => 'LEGIARTI000031781411', 'checkedAt' => '2026-12-05'],
		'CGI 1655 sexies' => ['version' => 'LEGIARTI000053543064', 'checkedAt' => '2026-10-29'],
		'CGI 1668' => ['version' => 'LEGIARTI000033836779', 'checkedAt' => '2026-10-29'],
		'CGI 1693 bis' => ['version' => 'LEGIARTI000022201890', 'repealedAt' => '2222-02-22', 'checkedAt' => '2026-10-30'],
		'CGI 1693 bis I' => ['article' => 'CGI 1693 bis'],
		'CGI 1693 bis II' => ['article' => 'CGI 1693 bis'],
		'CGI 1693 quater' => ['transcribed' => TRUE],
		'CGI 1724' => ['version' => 'LEGIARTI000006312863', 'checkedAt' => '2026-11-17'],
		'CGI 1770 duodecies' => ['version' => 'LEGIARTI000053546759', 'next' => 'LEGIARTI000054567638', 'checkedAt' => '2026-10-14'],
		'CGI 204' => ['version' => 'LEGIARTI000023374360', 'checkedAt' => '2026-12-08'],
		'CGI 206' => ['version' => 'LEGIARTI000054373514', 'checkedAt' => '2026-10-22'],
		'CGI 209' => ['version' => 'LEGIARTI000048847486', 'checkedAt' => '2026-10-05'],
		'CGI 209 I' => ['article' => 'CGI 209'],
		'CGI 209-0 A' => ['version' => 'LEGIARTI000037990551', 'checkedAt' => NULL],
		'CGI 217 octies' => ['version' => 'LEGIARTI000031817157', 'checkedAt' => '2026-10-28'],
		'CGI 219' => ['version' => 'LEGIARTI000053542939', 'checkedAt' => '2026-10-14'],
		'CGI 220 quinquies' => ['version' => 'LEGIARTI000053560738', 'checkedAt' => '2026-10-28'],
		'CGI 223' => ['version' => 'LEGIARTI000034387974', 'checkedAt' => '2026-10-29'],
		'CGI 235 ter X' => ['transcribed' => TRUE],
		'CGI 235 ter XB' => ['version' => 'LEGIARTI000051206139', 'next' => 'LEGIARTI000053154630', 'checkedAt' => '2026-10-03'],
		'CGI 235 ter ZC' => ['version' => 'LEGIARTI000031011715', 'checkedAt' => '2026-10-29'],
		'CGI 235 ter ZD bis' => ['transcribed' => TRUE],
		'CGI 235 ter ZE bis' => ['transcribed' => TRUE],
		'CGI 238 bis' => ['version' => 'LEGIARTI000054402913', 'next' => 'LEGIARTI000054140350', 'checkedAt' => '2026-11-02'],
		'CGI 238 bis K' => ['version' => 'LEGIARTI000031815581', 'checkedAt' => '2026-12-08'],
		'CGI 238 quindecies' => ['version' => 'LEGIARTI000051216496', 'checkedAt' => '2026-10-19'],
		'CGI 240' => ['version' => 'LEGIARTI000030751913', 'checkedAt' => '2026-10-13'],
		'CGI 244 quater L' => ['version' => 'LEGIARTI000053561953', 'checkedAt' => '2026-11-02'],
		'CGI 256' => ['version' => 'LEGIARTI000044983615', 'replacedBy' => ['CIBS L211-33', 'CIBS L211-47', 'CIBS L211-101'], 'replacedAt' => '2027-01-01', 'checkedAt' => NULL],
		'CGI 256 A' => ['version' => 'LEGIARTI000018619382', 'replacedBy' => ['CIBS L211-17', 'CIBS L211-22', 'CIBS L211-23'], 'replacedAt' => '2027-01-01', 'checkedAt' => NULL],
		'CGI 256 C' => ['version' => 'LEGIARTI000046872949', 'next' => 'LEGIARTI000051190942', 'checkedAt' => '2026-10-03'],
		'CGI 256 bis' => ['version' => 'LEGIARTI000044983608', 'replacedBy' => ['CIBS L211-5'], 'replacedAt' => '2027-01-01', 'checkedAt' => NULL],
		'CGI 257' => ['version' => 'LEGIARTI000046196126', 'repealedAt' => '2222-02-22', 'checkedAt' => '2026-11-09'],
		'CGI 259' => ['version' => 'LEGIARTI000021642728', 'replacedBy' => ['CIBS L211-92'], 'replacedAt' => '2027-01-01', 'checkedAt' => NULL],
		'CGI 259-1' => ['article' => 'CGI 259'],
		'CGI 260 CA' => ['version' => 'LEGIARTI000030752160', 'repealedAt' => '2222-02-22', 'checkedAt' => '2026-11-09'],
		'CGI 261' => ['version' => 'LEGIARTI000054374042', 'replacedBy' => ['CIBS L213-79', 'CIBS L213-80', 'CIBS L231-15', 'CIBS L231-16', 'CIBS L231-17'], 'replacedAt' => '2027-01-01', 'checkedAt' => '2026-10-14'],
		'CGI 261 C' => ['version' => 'LEGIARTI000041467574', 'replacedBy' => ['CIBS L213-142'], 'replacedAt' => '2027-01-01', 'checkedAt' => '2026-10-16'],
		'CGI 262' => ['version' => 'LEGIARTI000033469152', 'replacedBy' => ['CIBS L213-12', 'CIBS L213-14', 'CIBS L213-16'], 'replacedAt' => '2028-07-01', 'checkedAt' => NULL],
		'CGI 262 I' => ['article' => 'CGI 262'],
		'CGI 266' => ['version' => 'LEGIARTI000044983835', 'repealedAt' => '2222-02-22', 'checkedAt' => '2026-11-15'],
		'CGI 269' => ['version' => 'LEGIARTI000044983827', 'replacedBy' => ['CIBS L214-2', 'CIBS L214-6', 'CIBS L214-9'], 'replacedAt' => '2027-01-01', 'checkedAt' => '2026-10-09'],
		'CGI 271' => ['version' => 'LEGIARTI000053545646', 'replacedBy' => ['CIBS L222-2', 'CIBS L224-2'], 'replacedAt' => '2027-01-01', 'checkedAt' => '2026-10-06'],
		'CGI 272' => ['version' => 'LEGIARTI000031817248', 'repealedAt' => '2222-02-22', 'checkedAt' => '2026-11-23'],
		'CGI 275' => ['version' => 'LEGIARTI000041471102', 'replacedBy' => ['CIBS L213-17', 'CIBS L213-20', 'CIBS L213-21'], 'replacedAt' => '2027-01-01', 'checkedAt' => NULL],
		'CGI 278' => ['version' => 'LEGIARTI000026950057', 'replacedBy' => ['CIBS L213-151'], 'replacedAt' => '2027-01-01', 'checkedAt' => '2026-10-06'],
		'CGI 278 bis' => ['version' => 'LEGIARTI000046869153', 'replacedBy' => ['CIBS L213-174'], 'replacedAt' => '2027-01-01', 'checkedAt' => '2026-10-06'],
		'CGI 278-0 bis' => ['version' => 'LEGIARTI000053562844', 'replacedBy' => ['CIBS L213-159'], 'replacedAt' => '2027-01-01', 'checkedAt' => NULL],
		'CGI 279' => ['version' => 'LEGIARTI000053562872', 'replacedBy' => ['CIBS L213-262'], 'replacedAt' => '2027-01-01', 'checkedAt' => '2026-10-06'],
		'CGI 281 sexies' => ['version' => 'LEGIARTI000006309516', 'replacedBy' => ['CIBS L213-167', 'CIBS L213-169'], 'replacedAt' => '2027-01-01', 'checkedAt' => '2026-10-29'],
		'CGI 283' => ['version' => 'LEGIARTI000051214570', 'replacedBy' => ['CIBS L215-2', 'CIBS L215-5'], 'replacedAt' => '2027-01-01', 'checkedAt' => NULL],
		'CGI 283-1' => ['article' => 'CGI 283'],
		'CGI 283-2' => ['article' => 'CGI 283'],
		'CGI 286' => ['version' => 'LEGIARTI000054337091', 'replacedBy' => ['CIBS L216-40'], 'replacedAt' => '2027-01-01', 'checkedAt' => '2026-10-05'],
		'CGI 287' => ['version' => 'LEGIARTI000048826856', 'next' => 'LEGIARTI000051190827', 'checkedAt' => '2026-11-02'],
		'CGI 289' => ['version' => 'LEGIARTI000048827413', 'replacedBy' => ['CIBS L216-30', 'CIBS L216-32', 'CIBS L216-33', 'CIBS L216-34', 'CIBS L216-35', 'CIBS L216-36'], 'replacedAt' => '2027-01-01', 'checkedAt' => '2026-12-15'],
		'CGI 289 bis' => ['version' => 'LEGIARTI000053546660', 'next' => 'LEGIARTI000053576899', 'checkedAt' => '2026-10-18'],
		'CGI 290' => ['version' => 'LEGIARTI000053546668', 'repealedAt' => '2222-02-22', 'checkedAt' => '2026-10-18'],
		'CGI 293 B' => ['version' => 'LEGIARTI000052488142', 'replacedBy' => ['CIBS L233-3', 'CIBS L233-21'], 'replacedAt' => '2028-07-01', 'checkedAt' => '2026-12-15'],
		'CGI 293 E' => ['version' => 'LEGIARTI000048826675', 'repealedAt' => '2222-02-22', 'checkedAt' => '2026-11-09'],
		'CGI 294' => ['version' => 'LEGIARTI000027978194', 'replacedBy' => ['CIBS L211-7'], 'replacedAt' => '2027-01-01', 'checkedAt' => '2026-10-29'],
		'CGI 295' => ['version' => 'LEGIARTI000053545643', 'replacedBy' => ['CIBS L251-16'], 'replacedAt' => '2027-01-01', 'checkedAt' => '2026-10-29'],
		'CGI 296' => ['version' => 'LEGIARTI000028419532', 'replacedBy' => ['CIBS L213-151', 'CIBS L213-152'], 'replacedAt' => '2027-01-01', 'checkedAt' => '2026-10-29'],
		'CGI 296 bis' => ['version' => 'LEGIARTI000006309578', 'replacedBy' => ['CIBS L213-167', 'CIBS L213-169'], 'replacedAt' => '2027-01-01', 'checkedAt' => '2026-10-29'],
		'CGI 298' => ['version' => 'LEGIARTI000044873424', 'repealedAt' => '2222-02-22', 'checkedAt' => '2026-10-29'],
		'CGI 298 bis' => ['version' => 'LEGIARTI000044873402', 'repealedAt' => '2222-02-22', 'checkedAt' => '2026-10-20'],
		'CGI 298 quater' => ['version' => 'LEGIARTI000028417031', 'repealedAt' => '2222-02-22', 'checkedAt' => '2026-11-23'],
		'CGI 300 bis' => ['transcribed' => TRUE],
		'CGI 302 bis MB' => ['version' => 'LEGIARTI000048826666', 'next' => 'LEGIARTI000054567330', 'checkedAt' => '2026-10-01'],
		'CGI 302 bis N' => ['version' => 'LEGIARTI000022328089', 'checkedAt' => NULL],
		'CGI 302 bis S' => ['version' => 'LEGIARTI000041471216', 'next' => 'LEGIARTI000054567539', 'checkedAt' => '2026-10-03'],
		'CGI 302 bis T' => ['version' => 'LEGIARTI000021664460', 'checkedAt' => NULL],
		'CGI 302 bis WA' => ['transcribed' => TRUE],
		'CGI 302 bis WB' => ['transcribed' => TRUE],
		'CGI 302 bis WC' => ['transcribed' => TRUE],
		'CGI 302 bis WD' => ['transcribed' => TRUE],
		'CGI 302 bis Y' => ['transcribed' => TRUE],
		'CGI 302 bis ZG' => ['version' => 'LEGIARTI000054373392', 'checkedAt' => NULL],
		'CGI 302 bis ZH' => ['version' => 'LEGIARTI000038589476', 'checkedAt' => NULL],
		'CGI 302 bis ZI' => ['version' => 'LEGIARTI000054373381', 'checkedAt' => NULL],
		'CGI 302 bis ZO' => ['version' => 'LEGIARTI000048847435', 'checkedAt' => NULL],
		'CGI 302 septies A bis' => ['version' => 'LEGIARTI000054374027', 'next' => 'LEGIARTI000051221167', 'checkedAt' => '2026-11-02'],
		'CGI 302 septies A ter A' => ['version' => 'LEGIARTI000025842170', 'checkedAt' => '2026-12-06'],
		'CGI 37' => ['version' => 'LEGIARTI000006302252', 'checkedAt' => '2026-10-29'],
		'CGI 38' => ['version' => 'LEGIARTI000051203585', 'checkedAt' => '2026-11-02'],
		'CGI 39' => ['version' => 'LEGIARTI000053542680', 'next' => 'LEGIARTI000053154402', 'checkedAt' => '2026-10-03'],
		'CGI 39 A' => ['version' => 'LEGIARTI000037987291', 'checkedAt' => '2026-10-14'],
		'CGI 39 B' => ['version' => 'LEGIARTI000006302321', 'checkedAt' => '2026-12-02'],
		'CGI 39 decies' => ['version' => 'LEGIARTI000033817526', 'checkedAt' => '2026-12-08'],
		'CGI 39 duodecies' => ['version' => 'LEGIARTI000051203546', 'checkedAt' => '2026-12-02'],
		'CGI 39 quaterdecies' => ['version' => 'LEGIARTI000046860376', 'checkedAt' => '2026-12-08'],
		'CGI 39-1-1' => ['transcribed' => TRUE],
		'CGI 39-1-3' => ['article' => 'CGI 39'],
		'CGI 39-4' => ['article' => 'CGI 39'],
		'CGI 42 septies' => ['version' => 'LEGIARTI000046868472', 'checkedAt' => '2026-11-13'],
		'CGI 50-0' => ['version' => 'LEGIARTI000054373853', 'checkedAt' => '2026-10-07'],
		'CGI 53 A' => ['version' => 'LEGIARTI000006302451', 'checkedAt' => '2026-10-31'],
		'CGI 64 bis' => ['version' => 'LEGIARTI000044978423', 'checkedAt' => '2026-11-14'],
		'CGI 69' => ['version' => 'LEGIARTI000054373846', 'checkedAt' => '2026-10-19'],
		'CGI 69 D' => ['version' => 'LEGIARTI000033817535', 'checkedAt' => '2026-11-13'],
		'CGI 69 I' => ['article' => 'CGI 69'],
		'CGI 69 II' => ['article' => 'CGI 69'],
		'CGI 71' => ['version' => 'LEGIARTI000054373841', 'checkedAt' => '2026-10-07'],
		'CGI 72' => ['version' => 'LEGIARTI000022200706', 'checkedAt' => '2026-11-14'],
		'CGI 72 A' => ['version' => 'LEGIARTI000020052434', 'checkedAt' => '2026-11-23'],
		'CGI 72 B bis' => ['version' => 'LEGIARTI000037988760', 'checkedAt' => '2026-10-14'],
		'CGI 72 C' => ['version' => 'LEGIARTI000006307796', 'checkedAt' => '2026-12-08'],
		'CGI 72 E bis' => ['version' => 'LEGIARTI000039845828', 'checkedAt' => '2026-11-14'],
		'CGI 73' => ['version' => 'LEGIARTI000055114361', 'checkedAt' => '2026-11-23'],
		'CGI 73 A' => ['version' => 'LEGIARTI000053561939', 'checkedAt' => '2026-12-08'],
		'CGI 73 B' => ['version' => 'LEGIARTI000051765347', 'checkedAt' => '2026-12-08'],
		'CGI 73 C' => ['version' => 'LEGIARTI000022330029', 'checkedAt' => '2026-11-17'],
		'CGI 74' => ['version' => 'LEGIARTI000022200700', 'checkedAt' => '2026-10-18'],
		'CGI 75' => ['version' => 'LEGIARTI000037988716', 'checkedAt' => '2026-10-19'],
		'CGI 96 B' => ['version' => 'LEGIARTI000006302635', 'checkedAt' => '2026-11-01'],
		'CGI annexe II 242-0 A' => ['version' => 'LEGIARTI000006294431', 'checkedAt' => '2026-10-13'],
		'CGI annexe II 242-0 C' => ['version' => 'LEGIARTI000030066036', 'checkedAt' => '2026-10-13'],
		'CGI annexe II 242 nonies A' => ['version' => 'LEGIARTI000050811276', 'checkedAt' => '2026-10-14'],
		'CGI annexe II 173' => ['version' => 'LEGIARTI000022816591', 'checkedAt' => '2026-11-17'],
		'CGI annexe II 207' => ['version' => 'LEGIARTI000046086720', 'checkedAt' => '2026-10-18'],
		'CGI annexe II 208' => ['version' => 'LEGIARTI000043663240', 'checkedAt' => '2026-10-12'],
		'CGI annexe II 23' => ['version' => 'LEGIARTI000006293690', 'checkedAt' => '2026-12-02'],
		'CGI annexe III 359' => ['version' => 'LEGIARTI000006299811', 'checkedAt' => '2026-10-29'],
		'CGI annexe III 360 bis' => ['version' => 'LEGIARTI000006299585', 'checkedAt' => '2026-10-29'],
		'CGI annexe III 38' => ['version' => 'LEGIARTI000026348040', 'checkedAt' => '2026-10-29'],
		'CGI annexe III 38 decies' => ['version' => 'LEGIARTI000006296564', 'checkedAt' => '2026-11-17'],
		'CGI annexe III 38 quater' => ['version' => 'LEGIARTI000006296545', 'checkedAt' => '2026-11-15'],
		'CGI annexe III 38 sexdecies K' => ['version' => 'LEGIARTI000006296625', 'checkedAt' => '2026-11-14'],
		'CGI annexe III 38 sexdecies L' => ['version' => 'LEGIARTI000006296631', 'checkedAt' => '2026-11-14'],
		'CGI annexe III 38 sexdecies M' => ['version' => 'LEGIARTI000006297696', 'checkedAt' => '2026-11-14'],
		'CGI annexe III 38 sexdecies O' => ['version' => 'LEGIARTI000033289585', 'checkedAt' => NULL],
		'CGI annexe III 38 sexdecies OB' => ['version' => 'LEGIARTI000033289581', 'checkedAt' => '2026-11-14'],
		'CGI annexe III 38 sexdecies OD' => ['version' => 'LEGIARTI000033289576', 'checkedAt' => '2026-11-13'],
		'CGI annexe III 38 sexdecies Q' => ['version' => 'LEGIARTI000006296657', 'checkedAt' => '2026-10-31'],
		'CGI annexe III 48' => ['version' => 'LEGIARTI000043894504', 'checkedAt' => '2026-11-13'],
		'CGI annexe III 49 septies Z' => ['version' => 'LEGIARTI000054364261', 'checkedAt' => '2026-11-02'],
		'CGI annexe III 77' => ['version' => 'LEGIARTI000006298681', 'checkedAt' => NULL],
		'CGI annexe IV 37' => ['version' => 'LEGIARTI000006300365', 'checkedAt' => NULL],
		'CGI annexe IV 50 terdecies' => ['version' => 'LEGIARTI000026852293', 'checkedAt' => NULL],
		'CIBS A161-28' => ['version' => 'LEGIARTI000051359502', 'checkedAt' => '2026-11-07'],
		'CIBS D453-38' => ['version' => 'LEGIARTI000049804428', 'checkedAt' => NULL],
		'CIBS L162-4' => ['version' => 'LEGIARTI000051216656', 'replacedBy' => ['CGI 302 septies A bis'], 'replacedAt' => '2027-01-01', 'checkedAt' => '2026-11-05'],
		'CIBS L211-10' => ['version' => 'LEGIARTI000054526912', 'checkedAt' => '2026-12-12'],
		'CIBS L211-22' => ['version' => 'LEGIARTI000054526882', 'checkedAt' => '2026-12-12'],
		'CIBS L211-33' => ['version' => 'LEGIARTI000054526852', 'checkedAt' => NULL],
		'CIBS L211-4' => ['version' => 'LEGIARTI000054526930', 'checkedAt' => '2026-12-12'],
		'CIBS L211-47' => ['version' => 'LEGIARTI000054526818', 'checkedAt' => NULL],
		'CIBS L211-9' => ['version' => 'LEGIARTI000054526918', 'checkedAt' => '2026-12-12'],
		'CIBS L213-142' => ['version' => 'LEGIARTI000054526040', 'checkedAt' => '2026-10-16'],
		'CIBS L213-79' => ['version' => 'LEGIARTI000054526264', 'checkedAt' => '2026-10-14'],
		'CIBS L213-80' => ['version' => 'LEGIARTI000054526262', 'checkedAt' => '2026-10-14'],
		'CIBS L214-2' => ['version' => 'LEGIARTI000054525657', 'checkedAt' => NULL],
		'CIBS L216-25' => ['version' => 'LEGIARTI000054525421', 'checkedAt' => '2026-11-20'],
		'CIBS L216-40' => ['version' => 'LEGIARTI000054525377', 'checkedAt' => '2026-10-15'],
		'CIBS L221-36' => ['version' => 'LEGIARTI000054525193', 'checkedAt' => '2026-10-14'],
		'CIBS L222-2' => ['version' => 'LEGIARTI000054525181', 'checkedAt' => NULL],
		'CIBS L224-2' => ['version' => 'LEGIARTI000054525059', 'checkedAt' => NULL],
		'CIBS L231-15' => ['version' => 'LEGIARTI000054524927', 'checkedAt' => NULL],
		'CIBS L231-16' => ['version' => 'LEGIARTI000054524925', 'checkedAt' => NULL],
		'CIBS L231-17' => ['version' => 'LEGIARTI000054524923', 'checkedAt' => NULL],
		'CIBS L231-31' => ['version' => 'LEGIARTI000054524886', 'checkedAt' => '2026-10-18'],
		'CIBS L231-7' => ['version' => 'LEGIARTI000054524952', 'checkedAt' => NULL],
		'CIBS L231-8' => ['version' => 'LEGIARTI000054524950', 'checkedAt' => NULL],
		'CIBS L255-8' => ['version' => 'LEGIARTI000054523786', 'checkedAt' => NULL],
		'CIBS L312-37-1' => ['version' => 'LEGIARTI000051214602', 'checkedAt' => NULL],
		'CIBS L421-175' => ['version' => 'LEGIARTI000044602819', 'checkedAt' => NULL],
		'CIBS L421-181' => ['transcribed' => TRUE],
		'CIBS L421-94' => ['version' => 'LEGIARTI000051214931', 'checkedAt' => NULL],
		'CIBS L422-13' => ['transcribed' => TRUE],
		'CIBS L423-57' => ['version' => 'LEGIARTI000044602481', 'checkedAt' => NULL],
		'CIBS L425-1' => ['transcribed' => TRUE],
		'CIBS L452-28' => ['version' => 'LEGIARTI000048626059', 'checkedAt' => NULL],
		'CIBS L453-1' => ['version' => 'LEGIARTI000048626083', 'checkedAt' => NULL],
		'CIBS L453-25' => ['version' => 'LEGIARTI000048626135', 'checkedAt' => NULL],
		'CIBS L453-35' => ['version' => 'LEGIARTI000048626157', 'checkedAt' => NULL],
		'CIBS L453-45' => ['version' => 'LEGIARTI000048626181', 'checkedAt' => NULL],
		'CIBS L453-9' => ['version' => 'LEGIARTI000048626099', 'checkedAt' => NULL],
		'CIBS L454-16' => ['version' => 'LEGIARTI000048626323', 'checkedAt' => NULL],
		'CIBS L454-29' => ['version' => 'LEGIARTI000048626351', 'checkedAt' => NULL],
		'CIBS L455-28' => ['version' => 'LEGIARTI000048626539', 'checkedAt' => NULL],
		'CMF L133-7' => ['version' => 'LEGIARTI000035430443', 'checkedAt' => '2026-12-07'],
		'CMF L133-25' => ['version' => 'LEGIARTI000035430556', 'checkedAt' => '2026-12-07'],
		'CRPM D343-4' => ['version' => 'LEGIARTI000047522652', 'checkedAt' => NULL],
		'CRPM D343-5' => ['version' => 'LEGIARTI000051722751', 'checkedAt' => '2026-10-28'],
		'CRPM L233-2' => ['version' => 'LEGIARTI000006582719', 'checkedAt' => '2026-10-06'],
		'CRPM L251-17-1' => ['transcribed' => TRUE],
		'CRPM L253-8-2' => ['transcribed' => TRUE],
		'CRPM L320-1' => ['version' => 'LEGIARTI000051371885', 'checkedAt' => NULL],
		'CRPM L323-1' => ['version' => 'LEGIARTI000006583440', 'checkedAt' => '2026-10-06'],
		'CRPM L323-13' => ['version' => 'LEGIARTI000029593570', 'checkedAt' => '2026-10-19'],
		'CRPM L324-1' => ['version' => 'LEGIARTI000006583466', 'checkedAt' => '2026-10-06'],
		'CRPM L731-14' => ['version' => 'LEGIARTI000053282611', 'checkedAt' => '2026-11-17'],
		'CRPM L731-15' => ['version' => 'LEGIARTI000048683906', 'checkedAt' => '2026-11-17'],
		'CRPM L741-16' => ['version' => 'LEGIARTI000053280545', 'checkedAt' => NULL],
		'CRPM R233-4' => ['version' => 'LEGIARTI000044116307', 'checkedAt' => '2026-10-06'],
		'CRPM R523-5' => ['version' => 'LEGIARTI000033278524', 'checkedAt' => '2026-10-16'],
		'CSS L136-3' => ['version' => 'LEGIARTI000051284498', 'checkedAt' => '2026-11-17'],
		'JORFTEXT000033119261' => [],
		'JORFTEXT000042753580' => [],
		'JORFTEXT000053091516' => [],
		'JORFTEXT000053228465' => [],
		'JORFTEXT000054497139' => [],
		'LEGIARTI000006296564' => ['checkedAt' => '2026-11-17'],
		'LEGIARTI000006582719' => ['checkedAt' => '2026-10-06'],
		'LEGIARTI000006583440' => ['checkedAt' => '2026-10-06'],
		'LEGIARTI000006583466' => ['checkedAt' => '2026-10-06'],
		'LEGIARTI000018619382' => ['checkedAt' => '2026-11-17'],
		'LEGIARTI000020052434' => ['checkedAt' => '2026-11-23'],
		'LEGIARTI000021664460' => ['checkedAt' => NULL],
		'LEGIARTI000022200700' => ['checkedAt' => '2026-10-18'],
		'LEGIARTI000022200706' => ['checkedAt' => NULL],
		'LEGIARTI000022201890' => ['repealedAt' => '2222-02-22', 'checkedAt' => '2026-11-23'],
		'LEGIARTI000022328089' => ['checkedAt' => NULL],
		'LEGIARTI000022330029' => ['checkedAt' => '2026-11-17'],
		'LEGIARTI000025883370' => ['checkedAt' => '2026-11-02'],
		'LEGIARTI000026852293' => ['checkedAt' => NULL],
		'LEGIARTI000026950057' => ['checkedAt' => '2026-10-06'],
		'LEGIARTI000027804775' => ['checkedAt' => NULL],
		'LEGIARTI000027978194' => ['checkedAt' => '2026-10-29'],
		'LEGIARTI000028417031' => ['repealedAt' => '2222-02-22', 'checkedAt' => '2026-11-23'],
		'LEGIARTI000028419532' => ['checkedAt' => '2026-10-29'],
		'LEGIARTI000030927177' => ['checkedAt' => '2026-12-04'],
		'LEGIARTI000031817248' => ['repealedAt' => '2222-02-22', 'checkedAt' => '2026-11-23'],
		'LEGIARTI000032226990' => ['checkedAt' => NULL],
		'LEGIARTI000032364676' => ['checkedAt' => '2026-11-02'],
		'LEGIARTI000033289581' => ['checkedAt' => '2026-12-04'],
		'LEGIARTI000037526053' => ['next' => 'LEGIARTI000053189274', 'checkedAt' => '2026-10-15'],
		'LEGIARTI000037988716' => ['checkedAt' => NULL],
		'LEGIARTI000037988760' => ['checkedAt' => '2026-11-17'],
		'LEGIARTI000038586830' => ['checkedAt' => '2026-11-02'],
		'LEGIARTI000039845828' => ['checkedAt' => '2026-12-04'],
		'LEGIARTI000041471216' => ['next' => 'LEGIARTI000054567539', 'checkedAt' => '2026-10-03'],
		'LEGIARTI000042778699' => ['historical' => TRUE, 'checkedAt' => '2026-11-03'],
		'LEGIARTI000042913845' => ['historical' => TRUE, 'checkedAt' => '2026-11-03'],
		'LEGIARTI000043663240' => ['checkedAt' => '2026-10-12'],
		'LEGIARTI000044116307' => ['checkedAt' => '2026-10-06'],
		'LEGIARTI000044873402' => ['repealedAt' => '2222-02-22', 'checkedAt' => '2026-10-03'],
		'LEGIARTI000044873424' => ['repealedAt' => '2222-02-22', 'checkedAt' => '2026-11-23'],
		'LEGIARTI000044978423' => ['checkedAt' => '2026-11-02'],
		'LEGIARTI000044983100' => ['historical' => TRUE, 'checkedAt' => '2026-11-03'],
		'LEGIARTI000044983615' => ['checkedAt' => '2026-11-17'],
		'LEGIARTI000044983827' => ['checkedAt' => NULL],
		'LEGIARTI000046445544' => ['checkedAt' => '2026-10-06'],
		'LEGIARTI000046868472' => ['checkedAt' => '2026-11-17'],
		'LEGIARTI000046869153' => ['checkedAt' => '2026-10-06'],
		'LEGIARTI000047522652' => ['checkedAt' => NULL],
		'LEGIARTI000048525298' => ['checkedAt' => '2026-11-02'],
		'LEGIARTI000048535091' => ['checkedAt' => '2026-11-17'],
		'LEGIARTI000048539508' => ['checkedAt' => '2026-11-02'],
		'LEGIARTI000048683906' => ['checkedAt' => '2026-11-17'],
		'LEGIARTI000048826666' => ['next' => 'LEGIARTI000054567330', 'checkedAt' => '2026-10-03'],
		'LEGIARTI000048827413' => ['checkedAt' => NULL],
		'LEGIARTI000048833472' => ['historical' => TRUE, 'checkedAt' => '2026-11-03'],
		'LEGIARTI000049464063' => ['checkedAt' => '2026-12-10'],
		'LEGIARTI000051203585' => ['checkedAt' => '2026-11-17'],
		'LEGIARTI000051216656' => ['repealedAt' => '2027-01-01', 'checkedAt' => '2026-11-02'],
		'LEGIARTI000051221167' => ['checkedAt' => '2026-10-28'],
		'LEGIARTI000051284498' => ['checkedAt' => '2026-11-17'],
		'LEGIARTI000051371885' => ['checkedAt' => NULL],
		'LEGIARTI000051765347' => ['checkedAt' => '2026-11-17'],
		'LEGIARTI000051765352' => ['historical' => TRUE, 'checkedAt' => '2026-11-02'],
		'LEGIARTI000052488142' => ['checkedAt' => '2026-11-17'],
		'LEGIARTI000053282611' => ['checkedAt' => '2026-11-17'],
		'LEGIARTI000053544021' => ['checkedAt' => '2026-11-02'],
		'LEGIARTI000053545646' => ['checkedAt' => '2026-10-06'],
		'LEGIARTI000053546715' => ['checkedAt' => '2026-10-18'],
		'LEGIARTI000053561953' => ['checkedAt' => '2026-11-02'],
		'LEGIARTI000053562844' => ['checkedAt' => '2026-10-06'],
		'LEGIARTI000053562872' => ['checkedAt' => '2026-10-06'],
		'LEGIARTI000054337091' => ['checkedAt' => '2026-10-05'],
		'LEGIARTI000054373841' => ['checkedAt' => '2026-11-17'],
		'LEGIARTI000054373846' => ['checkedAt' => '2026-11-17'],
		'LEGIARTI000054374027' => ['next' => 'LEGIARTI000051221167', 'checkedAt' => '2026-11-02'],
		'LEGIARTI000055114361' => ['checkedAt' => '2026-11-23'],
		'LPF A47 A-1' => ['version' => 'LEGIARTI000027804775', 'checkedAt' => '2026-10-05'],
		'LPF L102 B' => ['version' => 'LEGIARTI000046869194', 'next' => 'LEGIARTI000054566874', 'checkedAt' => '2026-10-05'],
		'LPF L13' => ['version' => 'LEGIARTI000048838925', 'next' => 'LEGIARTI000054567375', 'checkedAt' => '2026-10-05'],
		'LPF L47 A' => ['version' => 'LEGIARTI000037526053', 'next' => 'LEGIARTI000053189274', 'checkedAt' => '2026-10-05'],
		'PCG 1011-5' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-07'],
		'PCG 1031-3' => ['version' => '2026-09-03', 'checkedAt' => '2026-11-19'],
		'PCG 1031-4' => ['version' => '2026-09-03', 'checkedAt' => '2026-11-19'],
		'PCG 112-2' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-07'],
		'PCG 1121-1' => ['version' => '2026-09-03', 'checkedAt' => '2026-11-16'],
		'PCG 1131-1' => ['version' => '2026-09-03', 'checkedAt' => '2026-11-23'],
		'PCG 1131-3' => ['version' => '2026-09-03', 'checkedAt' => '2026-11-23'],
		'PCG 1131-3 II' => ['article' => 'PCG 1131-3'],
		'PCG 1131-4' => ['version' => '2026-09-03', 'checkedAt' => '2026-11-23'],
		'PCG 1131-4 II' => ['article' => 'PCG 1131-4'],
		'PCG 1211-10' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-08'],
		'PCG 1211-12' => ['version' => '2026-09-03', 'checkedAt' => NULL],
		'PCG 1211-13' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-08'],
		'PCG 1212-21' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-20'],
		'PCG 1212-23' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-20'],
		'PCG 1212-26' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-31'],
		'PCG 1212-27' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-31'],
		'PCG 1212-29' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-19'],
		'PCG 1213' => ['version' => '2026-09-03', 'checkedAt' => '2026-11-30'],
		'PCG 1214-40' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-07'],
		'PCG 1214-41' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-07'],
		'PCG 1214-44' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-07'],
		'PCG 1214-45' => ['version' => '2026-09-03', 'checkedAt' => '2026-12-10'],
		'PCG 1214-47' => ['version' => '2026-09-03', 'checkedAt' => '2026-11-29'],
		'PCG 1214-48' => ['version' => '2026-09-03', 'checkedAt' => NULL],
		'PCG 1215-51' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-07'],
		'PCG 1215-53' => ['version' => '2026-09-03', 'checkedAt' => '2026-11-23'],
		'PCG 122-6' => ['version' => '2026-09-03', 'checkedAt' => '2026-11-26'],
		'PCG 1221' => ['version' => '2026-09-03', 'checkedAt' => '2026-11-23'],
		'PCG 1221-60' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-20'],
		'PCG 1221-65' => ['version' => '2026-09-03', 'checkedAt' => '2026-12-01'],
		'PCG 1221-68' => ['version' => '2026-09-03', 'checkedAt' => '2026-12-02'],
		'PCG 1222-71' => ['version' => '2026-09-03', 'checkedAt' => '2026-11-23'],
		'PCG 1222-78' => ['version' => '2026-09-03', 'checkedAt' => '2026-12-01'],
		'PCG 211-1' => ['version' => '2026-09-03', 'checkedAt' => '2026-11-23'],
		'PCG 211-6' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-20'],
		'PCG 213-20' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-20'],
		'PCG 213-31' => ['version' => '2026-09-03', 'checkedAt' => '2026-11-23'],
		'PCG 213-8' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-23'],
		'PCG 214-14' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-07'],
		'PCG 214-15' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-20'],
		'PCG 214-17' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-19'],
		'PCG 214-18' => ['version' => '2026-09-03', 'checkedAt' => NULL],
		'PCG 214-19' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-07'],
		'PCG 214-23' => ['version' => '2026-09-03', 'checkedAt' => '2026-11-23'],
		'PCG 214-4' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-19'],
		'PCG 214-5' => ['version' => '2026-09-03', 'checkedAt' => '2026-11-23'],
		'PCG 214-6' => ['version' => '2026-09-03', 'checkedAt' => '2026-11-23'],
		'PCG 214-8' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-19'],
		'PCG 312-1' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-07'],
		'PCG 323-9' => ['version' => '2026-09-03', 'checkedAt' => '2026-11-29'],
		'PCG 513-5' => ['version' => '2026-09-03', 'checkedAt' => '2026-11-23'],
		'PCG 745-6' => ['version' => '2026-09-03', 'checkedAt' => '2026-11-29'],
		'PCG 745-7' => ['version' => '2026-09-03', 'checkedAt' => '2026-11-29'],
		'PCG 811-5' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-07'],
		'PCG 821-1' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-07'],
		'PCG 822-1' => ['version' => '2026-09-03', 'checkedAt' => '2026-10-07'],
	];

	/**
	 * D'où se lit la version d'une entrée, NULL pour un renvoi ou un libellé recopié.
	 */
	public static function getSource(string $key): ?string {

		if(isset(self::REFERENCES[$key]['article']) or isset(self::REFERENCES[$key]['transcribed'])) {
			return NULL;
		}

		if(str_starts_with($key, 'BOI-')) {
			return self::BOFIP;
		}

		if(str_starts_with($key, 'JORF')) {
			return self::JORF;
		}

		if(str_starts_with($key, 'PCG ') or str_starts_with($key, 'ANC ')) {
			return self::ANC;
		}

		return self::LEGIFRANCE;

	}

	/**
	 * Le lien vers un texte dans une version : l'article de code sur Légifrance, le BOI sur le BOFIP,
	 * qui ne sert que sa version en vigueur. NULL pour un texte qui ne s'ouvre pas par une version,
	 * renvoi, Journal officiel ou règlement de l'ANC, et pour un article sans version.
	 */
	public static function getUrl(string $key, ?string $version): ?string {

		return match(self::getSource($key)) {
			self::LEGIFRANCE => ($version === NULL) ? NULL : 'https://www.legifrance.gouv.fr/codes/article_lc/'.$version,
			self::BOFIP => 'https://bofip.impots.gouv.fr/doctrine/'.$key,
			self::JORF, self::ANC, NULL => NULL,
		};

	}

	/**
	 * La version lue d'une entrée : celle qu'elle déclare, ou l'identifiant lui-même pour un
	 * `LEGIARTI…` cité tel quel.
	 */
	public static function getVersion(string $key): ?string {

		if(str_starts_with($key, 'LEGIARTI')) {
			return $key;
		}

		return self::REFERENCES[$key]['version'] ?? NULL;

	}

	/**
	 * Le numéro du règlement de l'ANC qui porte une entrée de la source `ANC` : `2014-03` pour un
	 * article du PCG, `2020-04` pour `ANC 2020-04 121-2`.
	 */
	public static function getAncRegulation(string $key): string {

		if(str_starts_with($key, 'PCG ')) {
			return CitationLib::ANC_PCG;
		}

		return explode(' ', $key)[1];

	}

	/**
	 * Une clé d'article découpée en code et numéro : `CGI annexe IV 50 terdecies-0` rend
	 * `['CGI annexe IV', '50 terdecies-0']`.
	 *
	 * @return array{0: string, 1: string}
	 */
	public static function splitArticle(string $key): array {

		preg_match('/^((?:'.implode('|', array_map(preg_quote(...), array_keys(CitationLib::CODES))).')(?: annexe (?:IV|I{1,3}))?) (.+)$/', $key, $match);

		return [$match[1], $match[2]];

	}

	/**
	 * Les clés citées dans le code qui désignent une entrée : elle-même, et celles qui y renvoient.
	 *
	 * @return string[]
	 */
	public static function getCitingKeys(string $key): array {

		$keys = [$key];

		foreach(self::REFERENCES as $citing => $reference) {
			if(($reference['article'] ?? NULL) === $key) {
				$keys[] = $citing;
			}
		}

		return $keys;

	}

	/**
	 * Les textes encore cités le jour où le code doit citer leur remplaçant (`replacedAt`), avec les
	 * fichiers qui les citent. Un lien `LEGIARTI…` suit l'entrée dont il est la version, un renvoi
	 * l'entrée à laquelle il renvoie, et un formulaire millésimé d'une année antérieure
	 * (`Ca3_2025.u.php`) garde le texte de son millésime.
	 *
	 * @return array<string, array{replacedBy: string[], replacedAt: string, files: string[]}>
	 */
	public static function getReplaced(array $citations, string $date, array $references = self::REFERENCES): array {

		$replaced = [];

		foreach($citations as $key => $files) {

			$owner = self::getReplacementOwner($key, $references);
			$replacedAt = $references[$owner]['replacedAt'] ?? NULL;

			if($replacedAt === NULL or $replacedAt > $date) {
				continue;
			}

			$files = array_values(array_filter($files, fn($file) => (
				preg_match('/_(\d{4})\.[a-z]\.php$/', $file, $match) === 0 or
				(int)$match[1] >= (int)substr($replacedAt, 0, 4)
			)));

			if($files !== []) {
				$replaced[$key] = [
					'replacedBy' => $references[$owner]['replacedBy'],
					'replacedAt' => $replacedAt,
					'files' => $files,
				];
			}

		}

		return $replaced;

	}

	/**
	 * L'entrée dont le remplacement vaut pour une clé : celle dont elle est la version pour un lien
	 * `LEGIARTI…`, celle à laquelle elle renvoie pour un renvoi, elle-même sinon.
	 */
	public static function getReplacementOwner(string $key, array $references = self::REFERENCES): string {

		foreach($references as $owner => $reference) {
			if(isset($reference['replacedAt']) and ($reference['version'] ?? NULL) === $key) {
				return $owner;
			}
		}

		return $references[$key]['article'] ?? $key;

	}

}
?>
