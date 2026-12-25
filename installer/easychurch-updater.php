<?php
/**
 * easychurch-updater.php – Einzeldatei-Updater.
 *
 * Diese Datei in den Ordner von easychurch legen (dorthin, wo `artisan` liegt) und im Browser aufrufen.
 * Der Updater prüft, ob auf GitHub eine neuere Version freigegeben ist, und spielt sie ein:
 *   Wartungsmodus an → Datenbank-Backup → Release laden und prüfen → Dateien austauschen (alte Version bleibt gesichert)
 *   → Datenbank aktualisieren → Wartungsmodus aus.
 * Nicht angetastet werden .env, easychurch.cnf, .kooldb.cnf, storage/, plugins/, plugin-data/ und public/uploads/.
 * Am Ende löscht sich der Updater selbst; für das nächste Update die Datei neu herunterladen.
 *
 * Lange Schritte laufen in vielen kurzen Anfragen mit Balken und Konsole, damit kein Zeitlimit von Webserver oder Proxy greift.
 *
 * Zugang: Schlüssel aus der Datei easychurch-updater.key.php (nur im Dateisystem lesbar, nicht über das Web).
 *
 * Diese Datei wird aus installer/src/ erzeugt (php installer/build.php). Änderungen bitte dort machen.
 */

declare(strict_types=1);

const EC_TOOL = 'Updater';
const EC_HEADLINE = 'easychurch aktualisieren';
const EC_SUB = 'Gemeindeverwaltung – Update auf die neueste Version';
const EC_STEPS = [1 => 'Prüfen', 2 => 'Aktualisieren', 3 => 'Fertig'];
const EC_DEFAULT_REPO = 'easychurch-ch/easychurch';
const EC_KEY_FILE = 'easychurch-updater.key.php';
const EC_AUTO_FILE = 'easychurch-updater.auto.php';   // Einmal-Token der Anwendung («Jetzt aktualisieren»): 5 Minuten gültig, wird beim ersten Gebrauch gelöscht

$dir = __DIR__;
@set_time_limit(0);
@ini_set('display_errors', '0');
@ini_set('memory_limit', '512M');
if (! @session_start()) {
    @session_save_path(sys_get_temp_dir());
    session_start();
}
$S = &$_SESSION['ecu'];
$S = $S ?? [];

const EC_LOGO = 'UklGRnoXAABXRUJQVlA4WAoAAAAQAAAAvwAAvwAAQUxQSJcFAAABoK0AkOIIakIIYQjDahjO3d3d3d3dbyWcu7u7ywe4uzwt+nTuriGsEYYQhqEoYt091dV1fhcRECRJktrkLMuNhhFGl1+gxI//8ZfLFUth38BQuRxF5aizXTuiZaIoWmaZ9vJ2Gp0HKC+z3HLLtDNZrhPLRMss15VHey7qSqDcTm8gDAo5vwSbnHDrUxNfV5fiZpICpM4jadQXvp986s5TNgt8UNzuxol6CkwjXZq4cYcia/ldHq+mwD1qj++U52pg7PMUvIj005E+joZuXACPonrtEDeFyhx4FnMXBaxsMQsexoc7MLrXXdsELyO5O2BilekUfI3ZVVjYqQoeR20PBo6KwetoHOfcCQl4Hslpjh3TBO8jOcGpPRogQDT3c2idGogQSxs4E74PQsTHoStPghjxqCN7pXJId3Gi9DkIEp8GLlwGosRlLj5nzDGB7WBhoUzvKi5TbMC19N9t/Mpj4ORX8tVHgTTgGGrvMcGqTedorZTII1mN1jkA8sxeQus1ibxF+01BTaAB5gJKG6USSbch/bgHXDBrp1C6WSa3UnpGJi9QmnT8Pkt7JM0Ei01nKX+S+tqdjAGuL4LvCV/58zWe3F/FCwXCl50lmdQDwjftdXcD7xaHhGLeQErgPYcLeh5FW0fQ1MqtBiner5u/3+I//Bp/+DXl1/enexP8Qw/RCBE92q1Yd3k8fZFM3E80SDm/Vu2hfIyfLqxq6Mlid9AEraBkHSINRHf6KDkbMs5rJzzAYMgKkT33g5nVAtYCSrbPqZntBGcxkwEwc0OZgI5ddZwKebJ4Im1kypRv526wlC1ZDxFfhBkS0jXhgKY0LDaIWb1vIX8pZDJRLzHrdOdsNdDXnZtinRKXT7ZINCMQAFKNPma/uyGvxu99o094doH8YtLFPgmlF4csZ0CmrkgCfeyYErtD4XXOkwwKtZuGsZzminRnY1FLG17+7tPF7j2gtrDGIyH21smNEq8DGd50d+ph0L2fZrss/0GCPBVjwmmqf2zRF9i6ikIAyFQBXUJ2vH3dBFefXNmLMx/Rolr2A8E1oMvbo870ZQGf8GqG+Trksjh7A6uB0Y+9HnxuZX25di3w7HcHng8jPQC0MyAZdt/b/FUhlF6zT3yUu8VSdZTkX/wHFemM/MzvgFDwTWw+5PVkgFrGj1FoliElRNKOEcMp67NCRENmVtClkJy5PKCHFnpSsJOpOkzVzdBw7joIhmtCczjItMhdF5eczVj8Xem/sDGg+T4E0QzJkHbWTKUylJCWxVmRcfO7uUUlUEN/4j3bZWDK25QOdqfASX7OqHNWdkzl0pQCMfOzrTuN7nSI2lKRTu5n0DVdhSwB9majzwoyhj4xSj/n6Kj3wdj052VkqoExpQzbOPEhpdcMT5P1al0dLZiSIAvErLu+pgjdbydDIogUCDfN4l5KZ1mcDd15myrVyYCRMyhtkoK7QASukW5FKVgSaICFgJJ6r1MBabymSF3Q9RckjHNorZIAoDTf2qxES70D4sRrithR4kgPolb8tvuvSA5fFqip83pfBFGITSuKXPizLH4M6akzZBmdoBwoTLebGCbzLqgNGu0mhHgd5SYu6HolF6FdpBzJPyeFl/KuqL73ZVj06YByF2tUJVBbR7mMjWrtSc/NbaLcxmZzPTt4a2Eb5To2+trv9u0myn1Ekz6vnFxOcYjg4bQ94aX03qJiEvv8DF7Gr3spPjH0aOKf5PEhxSq2eC31bK83NlPsYqd3PJpI3thBsYy17v3Vj+1/vHMdxTYKuz34Lffdf3xyj4LiHbk1TnhwtpawvFirkw+fsk5e+RH58nq7HHTMKWeMjHXFyMjIWKXSTqCTRyeDrjinUqm0M+pKpFLpbHfOOeeMndPZr1LpZNNJ7Jx2P3LWKYftsUGUV//LGQoAVlA4ILwRAACwTwCdASrAAMAAPj0ai0SiIaomJdYqkUAHiWZu3/O/e55GzAD8AIEA/AC6viE+6fir3I4KvI/ix+SXzDWD+8/gr92v931SaZPV/2//T/3X9xv8b8Ev8X7W/MC/S3/F/4D+7/rv8O37Ae5n+Z/871AfyP+uf9j/Ce8L/eP1u9w/9w/vX/A9wD+1f4z/2+1J/jPYW9AT+U/4T1bf9r+2/wU/1T/Xfs98Cn9D/v3/q9gD0AOnf4yfhL4af2f8gP3I7ZXwb7RZw360fe/yE/L3oN4AX4p/FP6z+QH5pco0AD8h/l/94/Mz+6ftv0nfWT/GfjN9AH6g/6/kEKAH8n/sP+c+5f6Wf4v/q/3j80Pa/+c/3z/jf4z4CP5P/Uf9h/c/3k/yf/////3d+wf9yPY4/ZT/5sZJl2WgVHCJNEJ1V5aEpHLz8PGmEsxnIrwt5Xoa+0+EmK/eVEAYMj6RK0+bcK0zM9z4CJVCv3j+7zbp4/ln7JGCkWQ3SN8LtG795NYzRDY/LF2CMUKrZsCjCVdMB86G5f59G3fcbnU66oNz/1nIfizZAFFz4tt+qmYO9pk7wbDcL59WSjRpjj5H6AFv0g6PKWxndIVrPwYHrM5qZ53E6i/jpJcWI7ZNsv62gT8ykBvExMr01QjhjDsqgsmeMqn6EM9AXj/Ome2pcjV2bDS3hdL492nRQiLtm0YyTmo56Vb/falkFAJ/H1uGfE0Fq7IU9UIj7QehIaj+xMosyo5DMg5VrEFnV6HcZn6I6LMsaRgdRggZIoQ9ctcI6KTsKMwRrJs5rlTTQptV49g/j3voYiqlMNT4sUCIqEy4GPacfqcwIf/+sVSDXp6Q1tykmmwRBojFxDAAAP7+7qoAAQXQG+IA+2eumRSjR9FynvmdzBZs/Z/+HObSL9/vsUX1mVS5DEkrfmVwvqLnZ7d+dpoqJZU2n/W7LkkBxmlsZFRyOpjcBt2BYkCxs5M/JYFHs5Lx55rfq3JZkUUkvrexbjZ9ipmgzO9dmycAtTaFOFlsTuarVR8VhgpMAc+gHCSJ4qbN+ClT7xuwRiDzSjcRKV1/MQn/pjS/Tq8yv91XRt9D29zuZrm8My4baMFvi86Vk8kcptGWheCADLSQjdfY1wUFuNz33L/zb/pwXSaBGmIttqJJU56tiXR+JSRdiKBaXaWB9W0xWP4SxirxrrFUF4prhtMuPdWxRSqHit1jyHCFbAfEgP4AVTgyad4BFAtALraXOXx3N/cahtwWTJzfB0WJ9kaHPZ99n0Q4MiiXL/TZhrlYGLQj5dDxY/GxvJDUDuI2tIwfrbE++cAMw+yeX4ATRDD7uDPYDjLflyS9/Z4oVtSTOt9PEiL2WmJrBkhLqwHQ0P24ZXOvxMp4opSnZQAbPnyeJka+/6Dl2mCo9+SBEtt4+0B6mJUTH7YMs/RFWJ87E/M9EYKQdo/bWCMszERJdlTcUm6vnHYa0vBTmGWeD83y8XuFj66PcDXK95V6GwhH6facIy4Fd+y2MTzxzvZ86R925Cxu1nfnkU3pZOxE8eR1/RFjrCiXHbF96Nk6utBXJ7FPK1tEawPp9x/kNlQfLodAFYAnem3jnenzZkeXfkCsXqrbyaQxp6STVGWTVw9it4UUQej1lIyKTgzUlzQ3Fvye6f+duufUCYyDRFwxm99vig0jPt20AGsrSTTiHRaTN433NM7fk6fsZJRDblAvdGmUFT1gueotItbMMDunmaiyE47ICQEVqSR+dJslVnAcPoZ3a1tJZGaeph7pD6UKgFCxd7nv/VHMmq131nA0gO1cM/vXAXr92W3//1SiXNGF66xMplPyjVYsPZ//xiH8qaVvv4ubArbqLjBh6gLX+ZMVF/yf6hoXcA7rdeLZuleUcL2aUSBL+THgoJ0o6QVTsc0sK6aIZgemCQaXC7iUwXXUJwB5wI9wlW5Hr9dfEnK2vxvnnZEHTMk8zXTwwjtiuROj5O6yD/NgqBmgrYWg6nwfB7HkoNdRSdo6rpq0rTi312WYXDGqcJpm3zNDGroZFVLPaB3Xf0QdleKatWRB44I5LtWvo5iVl9JHFKH6GsDV8jNFhYKhyYuntYnSkYqZpV3+Ib1WivLmFaOMSneFzLcaYIwAaS1ABKWFWNbeOYK9PY1YdKMLKK6aIdS2OxoqVa1XutV9BDQGMmujjBFDEiCJchkI0ZvRCzrBsmh8hTM7lu3zlnb1yCRfBNy5q5dI02CToae/3zLL0ev75er6+hnpyDk3I0oYH/2VsL63vmE+GGY6UpHhidHWkUSnqNwp2V0kIollDhFLL40RuaTIfavE+exO5NEIfEWr8NHmXupOI2uJyH2SdqP1njDlKf9fSCUo8T+Vxm/yIzyizUOQp+A5FrlYcmrQ99b2dRx3/bj9XC6rVWkVXcFsdmu/D5GgqfAJAuPp2oktsEO1n7m+GxPQw6Z4cD4n8LdCSsQmm3wN2EkuqXtAJJNgXG4EIfhPAsXOaHgqqHDrtzrKC+bsyGjiVgJPCr91Bsq2UzI+m+wuRZOreIV8QpLn9DlH7TCUuv5faaL+HtAPV51xU2D3hVrfff84+3R5bHy6ESBJs3SvNP+KGcWH/Zc3/wweIO0OkriJLGGmrBJYDexOevZQS6Frf4ltBieVoWcPNHBArHDK7x5Fr6AOVbw3+EVFHvwX089sgXO9P9Sx55dQ3IAk3MSg1YF1BsnmBtSbpsz+PF4xxVQoJz0+b+qnpZt06hKAyDyZxM48+9TojE14yjaONzCOsn1Z2ExVxpVh0FP/bY+GHezoOpXVf+nBstowvM/PNgSyOzhn7NjNbLmjfOjIiLGsfPJQQ8pzpxJFcBd54SKnwRz58fsKCcFn022R2nzniu5zpQr6kc+jlZXgC8UXZ/zvgQdm6s9+Biq3uhT9DFgdXEAgzdJNdiS0X1LTVyftI1mOF9z8bwTw8ZqpYvgkE0ksZCaitKOdpiVoHso/CGgT55Dfp5fk72wCqhIc24sOLmywaxu58EyH3qrAZlFA/B5wl4JWYfDRk08NQs8kpHpusfe8u1XfeymFa/PDUo5QEXXEmsDU7vekHUyaoJv7+f2t8haMeCFQO+IUh/4T/Eswb5X7GvgwIgHPllo3WuvLMUOgbQflSG8XcK/LWYSRCZbX14TNToYr8Oc5cQoIO8xF8gVYgHktOzGblKo2Mp4aIXXdDGUJNyMi1UQz6W/dGHmfAG+gHVlmfQo62hQJ8EwnNAEy/dYO624A16dkz+7AqNK4eGHG40rfUsq77AhSiAFw563fH/Bas7rcYy3t+pWercAF8Q8Yx0ZDNJOyGISTEDB0yYgqpS8+Z8QX1+TJz/+5TuG8HwRj/NXAdoNBQTaHzUi53wI0X+768exhAI6nVXUh648ZGvdRaLfYY0sm3zf6UyTrEXUJOEH/lC6G3rLvvA5D2DBCcA3E3XsshJaokAPd8lW6FUVqD+JRwf8RGnkW++M5u6gYo6RQinAuHQ4mFxjsVFhaMDp+aGw9IYC/+8xcrznVYooxzmPOX4qwzdyUZnb6vjNadO85NwrUPqmND2HXT+TlTmPBYYlfPkInq/ASbZLS1ilv3aRY8UBBpEl+OVqLFQzr6wxJ/V9G+IrVgt/wCSeP6+HTHfAgfYvXhU99X8Xr2S/VdmN7ODnD8YnxI/6AH7AmIaV0Uv5Lnhe8PcxGyjTkCVQhoRomfIkuq5JfRs5gyNpzEvTxtDo79YLctnAgkcZ1r/974oh2oNm1BnaKIdNNt7m+TLZSnKrcy0PadY94ejDl3QwY7fM9dJ0zMCJixRiYNLZSI6hsdsVckSFXp9he/pwvVglIty7kPzU1cbpn7emurm0JwIpPwg6IptS4rbtufP6Mr1BucHdqcKGS2OIn5iAzfyBFCY54Oc9wCIkMKVvH0Gehe16L7TjVA0zSxTswq55SILAc7qstZ7TP9bXKeFNWsBHpoSamkHtztSz3PipXU3I/YjIg/7hVUwNWQopmfOXhmvtYehRa7zFbe61VtXvhpdG/TMI8xvtVVC8KJn+YZqdUzYOPciUszW4PDDHcDRO/e8+7v1yhrYZA2+f5HaaqA5bvv+tTU7udw+pXjYXVD/q+uXh6Ae8yKSy88rEbWB/exLmP+mvg7n0NRKXIHJiYFsxh4/Ru6B/jCA/s9sp/2lon3wUE7y5WZBm5REFhtmy1giV/IOfstlJaPT0CzbGF//rqxm3WuvR89K6k/jHKulfgmyiYYRDDhpPrBBFJsiLCZkv18bmGJWgSPbsd5X5wSzlOzd9Pl5SGtaOi0J692pP5Dql//6mhqBokTMasJv1T5swv96X9634r2xU3Rkr/9MIyWJ8Oylf66Mvwh6VCDHbmyc+wnDPUvP/Dcugif2Bl3wHhcV+eGL3t/SOEvhIWnU3o4Air4GQzcqa7Wn6iol1FpOozkf6VPHAH7QcKrJUlvzv40Gu+00AKGRSCl0USEfjHllPGlpcpu/WubX6MBq2PrL0nR9wqPdZalusCShn4tbAaxT2viRpclKPEsv7gckGrVqVY6RuuH4BIAVxOrVb4HbuKAoElNkSYwfOjxZ+g32wPx3GXbJEX5tT+s/YsUN5k8y+3ez7I25zhxm4JtGcCIBLQR9ILlVv8X2ypb6N1t+49JmHXhmy8UPW/iLcokV9BsOqUOOWs167o7PtBs8Z7bfrf3JezlZfQB+sztuW+/Ei0LxAN16zgudrB9KighkTrYsfxOZlDgHye2RXkmD+83UrsnCAppxxT+sb27sMEmwPOteD8nfwuPoTJI5C7rkp0jdDzhcprhkxXe+/TY4Fwn9xjQKahI1onBK5Soy1YnnqmMMRu6co5ELZHj2jERQN/u+s9hqDpbRZYq2W6tE+UZvFBhXEjkgkSUJMBh/zaIC64erDQGUrU1f//mfK3Y75tbqkchJc1gFbVz9zRcXPZE/c86bKvBts2DU94PDXz+rXuO7SbCfcasj0e3Vs/gdZbgaEe1GOwZhSJG2A3tiOTMNYmzhqXLFpW7fYVzlgExpA5AfiScbtG3xKNJyekJYE/NNbnRE2zh5oCQ9cBagJwskuA+8ngvinkR8Djr4gV5cijYE/L362oKPXxadANdywbFVxc90PMHylTU/8fogS5pSTrtdf4m1vVyQYSn/BCWZt0gInyW9OZ365rshgp8jPI6jWgdAE5nsnBhtSsdVLyvOUGYXliRiWLhq4E7iiRJe3MnCePeHFoLQOM7Xu4RwMvND5u+RGZT0E3j8DgDqr43LKZkHegT9okej481lUM2HsfSoRMuDft3Xt2iluIWNq31XI/+AxfmcDg24yY1ZV2mr0ODwzbLnh9/BPvRY0SYOdDu4940UUP5jeXii+HQ+16rnr37lNhBMrEM3v9HYfRvs1Lk1XjwPj2Mut+Pt4i0npYYmS7lpzTPp07fxno7nYBqgM5eXGkgtCZoyVwy/pkCNnTY70ikehbmW7NY9+RCWY3UzkPzX+rpJBgL7FEimEBm7SsUWoXi1q9QFAJnNLljqYQWxeORJl0KPYxUtorSnIrf8pj0DAug2kkGPSnK1A7mKgPBGCz+uKrUhOmDBhu34g+dpEvSHnsCy4vb2SP1URJ4w4BkXdPQfshRbm8AlgAHvwcfk+xe7RAheyugpNdViCy+Trh0fw0A0FlNx7NCUa00N2pZUdKb0HPVxKfUPz4h8SCcjcyblaTGaF/tSQD8eELeeWBHp1lUpjJoc7iAH+rZiH8oF1xQouW1ZmGNNrTznuNRdmyzcJZTPL0M/v3d4sR9LsLi6BgYwZJ/452xGNN9cf1WYrhC4DTv/+qZFR+Nj+6EIa51b634Lv69FrLV42bM0nP9PgGsaW7caVzONQGUi7nK6pJAQ6dyurwU6qXK3GTBmsBVwOsGDfRXYZOkLsOu0Us/01gPy8j4q9v7ScJHB1/1Ztl/mHG7y8s5J1kuM74zXnfAi451o/Lr+UstulIGr2GmpswTB58Zv9YP6ec9xqLs2WZ/GuC1rmwrAxIuHW3SmT9GXwjWgGE4mC0MJIJINqApjgdtVrw3da7H/v3aE1BUAAAAAAAAAAAAAAA';
const EC_BUDGET_SECONDS = 15;   // Länge einer Anfrage: kürzer als jedes übliche Zeitlimit von Webserver und Proxy

// ------------------------------------------------------------------ Hilfsfunktionen

function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function api_base(): string
{
    return rtrim((string) (getenv('EASYCHURCH_GITHUB_API') ?: 'https://api.github.com'), '/');
}

/** Zeit in Sekunden, die eine einzelne Anfrage höchstens arbeiten soll (zum Testen über Umgebungsvariable änderbar). */
function budget(): float
{
    return max(1.0, (float) (getenv('EASYCHURCH_INSTALLER_BUDGET') ?: EC_BUDGET_SECONDS));
}

/** HTTP-Abfrage per curl (Text). @return array{0:int,1:string,2:string} Status, Inhalt, Fehler */
function http_get(string $url, ?string $token = null, string $accept = 'application/vnd.github+json', ?string $unused = null, int $timeout = 30): array
{
    $ch = curl_init($url);
    $headers = ['Accept: '.$accept, 'User-Agent: easychurch-'.strtolower(EC_TOOL), 'X-GitHub-Api-Version: 2022-11-28'];
    if ($token) {
        $headers[] = 'Authorization: Bearer '.$token;
    }
    curl_setopt_array($ch, [CURLOPT_HTTPHEADER => $headers, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => $timeout, CURLOPT_RETURNTRANSFER => true]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($token && in_array($status, [401, 403, 404], true)) {
        return http_get($url, null, $accept, $unused, $timeout);   // öffentliches Repository: abgelaufener oder fremder Token soll nicht stören
    }

    return [$status, (string) $body, $err];
}

/**
 * Datei in Teilen laden: setzt bei $offset fort (HTTP Range) und läuft höchstens $seconds. So bleibt jede Anfrage kurz.
 *
 * @return array{status:int,errno:int,error:string,size:int} Status, curl-Fehlernummer (28 = Zeitbudget abgelaufen, normal), Dateigrösse jetzt
 */
function http_download(string $url, ?string $token, string $dest, int $offset, float $seconds): array
{
    $fh = fopen($dest, $offset > 0 ? 'c+b' : 'wb');
    if (! $fh) {
        return ['status' => 0, 'errno' => 0, 'error' => 'Datei nicht schreibbar: '.$dest, 'size' => 0];
    }
    $ch = curl_init($url);
    $headers = ['Accept: application/octet-stream', 'User-Agent: easychurch-'.strtolower(EC_TOOL)];
    if ($token) {
        $headers[] = 'Authorization: Bearer '.$token;
    }
    $status = 0;
    $started = false;
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => $headers, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => max(2, (int) ceil($seconds)),
        CURLOPT_HEADERFUNCTION => function ($c, string $line) use (&$status): int {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status = (int) $m[1];
            }

            return strlen($line);
        },
        CURLOPT_WRITEFUNCTION => function ($c, string $data) use (&$status, &$started, $fh, &$offset): int {
            if ($status >= 400) {
                return strlen($data);   // Fehlerseite nicht in die Datei schreiben
            }
            if (! $started) {
                $started = true;
                if ($offset > 0 && $status === 200) {
                    ftruncate($fh, 0);   // Server ignoriert Range: von vorn
                    $offset = 0;
                }
                fseek($fh, $offset);
            }
            fwrite($fh, $data);

            return strlen($data);
        },
    ]);
    if ($offset > 0) {
        curl_setopt($ch, CURLOPT_RANGE, $offset.'-');
    }
    curl_exec($ch);
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    $status = $status ?: (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    fflush($fh);
    fclose($fh);
    clearstatcache(true, $dest);
    if ($token && in_array($status, [401, 403, 404], true)) {
        return http_download($url, null, $dest, $offset, $seconds);   // öffentliches Repository: ohne Token nochmals
    }

    return ['status' => $status, 'errno' => $errno, 'error' => $error, 'size' => is_file($dest) ? (int) filesize($dest) : 0];
}

/** Neuestes Release: Version, zip (Adresse, Grösse), sha256-Adresse. @return array{0:?array,1:?string} */
function latest_release(string $repo, ?string $token): array
{
    if (! preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo)) {
        return [null, 'Ungültiges Repository (erwartet: besitzer/name).'];
    }
    [$st, $body, $err] = http_get(api_base()."/repos/{$repo}/releases/latest", $token);
    if ($err !== '') {
        return [null, 'GitHub nicht erreichbar: '.$err];
    }
    if ($st === 404) {
        return [null, 'Kein Release gefunden. Bei einem privaten Repository fehlt das Token oder hat kein Leserecht («Contents: Read-only»).'];
    }
    if ($st === 401 || $st === 403) {
        return [null, 'GitHub hat den Zugriff abgelehnt (Status '.$st.'). Token prüfen.'];
    }
    $j = json_decode($body, true);
    if ($st !== 200 || ! is_array($j)) {
        return [null, 'GitHub antwortete mit Status '.$st.'.'];
    }
    $zip = $sha = null;
    foreach ($j['assets'] ?? [] as $a) {
        $n = (string) ($a['name'] ?? '');
        if (str_ends_with($n, '.zip')) {
            $zip = $a;
        } elseif (str_ends_with($n, '.zip.sha256')) {
            $sha = $a;
        }
    }
    if (! $zip) {
        return [null, 'Das Release enthält kein Zip-Archiv.'];
    }

    return [['version' => ltrim((string) ($j['tag_name'] ?? ''), 'vV'), 'zip' => $zip['url'] ?? $zip['browser_download_url'], 'size' => (int) ($zip['size'] ?? 0),
        'sha' => $sha['url'] ?? ($sha['browser_download_url'] ?? null), 'name' => $zip['name'], 'url' => $j['html_url'] ?? null], null];
}

/**
 * Zip in Teilen auslegen: ab Eintrag $i, höchstens bis $deadline. Schützt vor Pfaden ausserhalb des Ordners
 * und überschreibt keine Konfiguration. @return string Fehlertext oder ''
 */
function extract_batch(string $zipFile, string $target, int &$i, float $deadline, int &$total): string
{
    $zip = new ZipArchive;
    if ($zip->open($zipFile) !== true) {
        return 'Das Archiv lässt sich nicht öffnen.';
    }
    $total = $zip->numFiles;
    $skip = ['.env', 'easychurch.cnf', '.kooldb.cnf'];
    for (; $i < $total; $i++) {
        if (microtime(true) > $deadline) {
            break;
        }
        $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
        if ($name === '' || str_starts_with($name, '/') || preg_match('#(^|/)\.\.(/|$)#', $name) || str_contains($name, ':')) {
            $zip->close();

            return 'Unzulässiger Pfad im Archiv: '.$name;
        }
        if (in_array($name, $skip, true)) {
            continue;
        }
        $path = $target.'/'.$name;
        if (str_ends_with($name, '/')) {
            if (! is_dir($path) && ! @mkdir($path, 0775, true)) {
                $zip->close();

                return 'Ordner nicht anlegbar: '.$name;
            }

            continue;
        }
        if (! is_dir(dirname($path)) && ! @mkdir(dirname($path), 0775, true)) {
            $zip->close();

            return 'Ordner nicht anlegbar: '.dirname($name);
        }
        $in = $zip->getStream($zip->getNameIndex($i));
        $out = $in ? @fopen($path, 'wb') : false;
        if (! $in || ! $out) {
            $zip->close();

            return 'Datei nicht schreibbar: '.$name.' (Schreibrechte auf den Ordner prüfen).';
        }
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
    }
    $zip->close();

    return '';
}

function rrmdir(string $p): void
{
    if (is_link($p) || is_file($p)) {
        @unlink($p);

        return;
    }
    foreach (@scandir($p) ?: [] as $f) {
        if ($f !== '.' && $f !== '..') {
            rrmdir($p.'/'.$f);
        }
    }
    @rmdir($p);
}

/** Wert für die .env: einfach, in einfachen Anführungszeichen (Sonderzeichen wie $ # Leerzeichen) oder in doppelten mit Maskierung. */
function env_quote(string $value): string
{
    $value = str_replace(["\r", "\n"], '', $value);
    if ($value === '' || preg_match('/^[A-Za-z0-9_.:\/@+=-]+$/', $value)) {
        return $value;
    }
    if (! str_contains($value, "'") && ! str_contains($value, '\\')) {
        return "'".$value."'";
    }

    return '"'.preg_replace('/(["\\\\$])/', '\\\\$1', $value).'"';
}

function set_env_line(string $text, string $key, string $value): string
{
    $line = $key.'='.env_quote($value);
    $re = '/^'.preg_quote($key, '/').'=.*$/m';

    return preg_match($re, $text) ? (string) preg_replace_callback($re, fn () => $line, $text) : rtrim($text)."\n".$line."\n";
}

/** .env lesen: Schlüssel → Wert (Anführungszeichen entfernt, Kommentare und Leerzeilen ignoriert). @return array<string,string> */
function env_read(string $file): array
{
    $out = [];
    foreach (is_file($file) ? (file($file, FILE_IGNORE_NEW_LINES) ?: []) : [] as $line) {
        if (! preg_match('/^\s*(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*?)\s*$/', $line, $m)) {
            continue;
        }
        $v = $m[2];
        if (strlen($v) >= 2 && ($v[0] === '"' || $v[0] === "'") && substr($v, -1) === $v[0]) {
            $q = $v[0];
            $v = substr($v, 1, -1);
            if ($q === '"') {
                $v = (string) preg_replace_callback('/\\\\(["\\\\$])/', fn ($x) => $x[1], $v);
            }
        } else {
            $v = trim((string) preg_replace('/\s+#.*$/', '', $v));
        }
        $out[$m[1]] = $v;
    }

    return $out;
}

function ini_value(string $v): string
{
    return str_replace(["\r", "\n", '"'], '', $v);
}

function app_url_guess(): string
{
    $https = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $path = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');

    return ($https ? 'https' : 'http').'://'.($_SERVER['HTTP_HOST'] ?? 'localhost').$path;
}

function csrf(): string
{
    $_SESSION['ec_csrf'] = $_SESSION['ec_csrf'] ?? bin2hex(random_bytes(16));

    return $_SESSION['ec_csrf'];
}

/** Wert nur für diesen Prozess setzen (Laravel liest Umgebungsvariablen vor der .env). */
function put_env(string $k, string $v): void
{
    putenv("{$k}={$v}");
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}

/** Letzte Zeilen des Anwendungs-Logs (für die Fehleranzeige). */
function log_tail(string $dir, int $lines = 12): string
{
    $f = $dir.'/storage/logs/laravel.log';
    if (! is_file($f) || ! is_readable($f)) {
        return '';
    }
    $size = filesize($f);
    $h = fopen($f, 'rb');
    fseek($h, max(0, $size - 12000));
    $txt = (string) stream_get_contents($h);
    fclose($h);
    // Von der letzten Fehlerzeile an; Stacktrace-Zeilen (#12 …) weglassen
    $all = preg_split('/\R/', $txt);
    $start = 0;
    foreach ($all as $i => $l) {
        if (preg_match('/^\[\d{4}-\d{2}-\d{2} .*\] \w+\.ERROR/', $l)) {
            $start = $i;
        }
    }
    $out = array_filter(array_slice($all, $start), fn ($l) => ! preg_match('/^#\d+ /', $l));

    return mb_substr(implode("\n", array_slice($out, 0, $lines)), 0, 3000);
}

// ------------------------------------------------------------------ Seite

/** Kopf der Seite bis und mit Schritt-Anzeige. */
function page_head(string $title, int $step): string
{
    $nav = '';
    foreach (EC_STEPS as $n => $label) {
        $nav .= '<li class="'.($n === $step ? 'on' : ($n < $step ? 'done' : '')).'">'.$n.'. '.h($label).'</li>';
    }

    return '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.h($title).' – easychurch '.EC_TOOL.'</title><link rel="icon" href="data:image/webp;base64,'.EC_LOGO.'"><style>'
        .'body{font:15px/1.5 system-ui,sans-serif;background:#f3f5f7;color:#283241;margin:0}main{max-width:680px;margin:24px auto;padding:0 16px}'
        .'h1{font-size:22px;margin:0 0 4px}.card{background:#fff;border-radius:12px;padding:22px;box-shadow:0 1px 4px #0002;margin:14px 0}'
        .'ol.steps{display:flex;gap:6px;list-style:none;padding:0;margin:14px 0;font-size:13px}ol.steps li{flex:1;padding:6px 8px;border-radius:8px;background:#e3e8ec;text-align:center}'
        .'ol.steps li.on{background:#367591;color:#fff;font-weight:600}ol.steps li.done{background:#c9e0c0}'
        .'label{display:block;margin:12px 0 4px;font-weight:600}input[type=text],input[type=password],input[type=number]{width:100%;box-sizing:border-box;padding:9px;border:1px solid #b8c0c8;border-radius:8px;font:inherit}'
        .'.hint{font-size:13px;color:#5b6674;margin:3px 0 0}.btn{display:inline-block;margin-top:18px;padding:10px 18px;border:0;border-radius:8px;background:#367591;color:#fff;font:inherit;font-weight:600;cursor:pointer;text-decoration:none}'
        .'.btn.sec{background:#e3e8ec;color:#283241}table{width:100%;border-collapse:collapse}td{padding:5px 4px;border-bottom:1px solid #e3e8ec}'
        .'.ok{color:#2a7d3a;font-weight:600}.bad{color:#b42318;font-weight:600}.warn{color:#b26a00;font-weight:600}.err{background:#fde8e6;border-left:4px solid #b42318;padding:10px 12px;border-radius:6px;margin:10px 0}'
        .'.note{background:#fff4dc;border-left:4px solid #b26a00;padding:10px 12px;border-radius:6px;margin:10px 0}code{background:#eef1f4;padding:1px 5px;border-radius:4px}'
        .'.bar{background:#e3e8ec;border-radius:8px;height:14px;overflow:hidden}#bar{height:100%;width:0;background:#367591;transition:width .3s}'
        .'#con{background:#1f2733;color:#d7dee6;border-radius:8px;padding:12px;height:230px;overflow:auto;font:12px/1.5 ui-monospace,Consolas,monospace;margin:12px 0 0}#con div{white-space:pre-wrap}#con .ok{color:#8fd19e;font-weight:400}#con .bad{color:#ff9b93;font-weight:400}'
        .'.row{display:flex;gap:12px}.row>div{flex:1}.head{display:flex;align-items:center;gap:16px;margin-bottom:6px}.head img{width:72px;height:72px}.head h1{font-size:24px;margin:0}.sub{color:#5b6674;margin:0}</style></head><body><main><div class="head"><img src="data:image/webp;base64,'.EC_LOGO.'" alt="easychurch"><div><h1>'.EC_HEADLINE.'</h1><p class="sub">'.EC_SUB.'</p></div></div>'
        .($step > 0 ? '<ol class="steps">'.$nav.'</ol>' : '');
}

function page(string $title, int $step, string $body): never
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo page_head($title, $step).$body.'</main></body></html>';
    exit;
}

function form_open(string $action): string
{
    return '<form method="post"><input type="hidden" name="csrf" value="'.h(csrf()).'"><input type="hidden" name="action" value="'.h($action).'">';
}

function err_box(?string $e): string
{
    return $e ? '<div class="err" role="alert">'.nl2br(h($e)).'</div>' : '';
}

function redirect(string $url): never
{
    header('Location: '.$url);
    exit;
}

// ------------------------------------------------------------------ Aufgaben in kurzen Anfragen (Balken und Konsole)
//
// Lange Vorgänge (Download, Auslegen, Datenbank aufbauen) laufen nicht in einer einzigen Anfrage, sondern als Folge kurzer Anfragen
// von je etwa 15 Sekunden. Jede Aufgabe merkt sich ihren Stand in der Sitzung und kann beliebig oft aufgerufen werden: Bricht eine
// Anfrage ab (Zeitlimit von Webserver oder Proxy), versucht die Seite es einfach nochmals und macht dort weiter.

/** @var list<array{0:string,1:string}> */
$GLOBALS['ec_log'] = [];

function tlog(string $text, string $class = ''): void
{
    $GLOBALS['ec_log'][] = [$text, $class];
}

function task_reply(array $data): never
{
    $GLOBALS['ec_in_task'] = false;
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data + ['log' => $GLOBALS['ec_log']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** Aufgabe läuft weiter ($done = false) oder ist fertig. $pct = Fortschritt dieser Aufgabe in Prozent. */
function task_ok(float $pct, bool $done, string $label = ''): never
{
    task_reply(['ok' => true, 'done' => $done, 'pct' => max(0, min(100, $pct)), 'label' => $label]);
}

function task_fail(string $message): never
{
    tlog('FEHLER: '.$message, 'bad');
    task_reply(['ok' => false, 'error' => $message]);
}

/** Schwere PHP-Fehler in einer Aufgabe als Fehlermeldung zurückgeben (sonst käme eine leere Antwort). */
function register_task_shutdown(): void
{
    register_shutdown_function(function (): void {
        $e = error_get_last();
        if (! empty($GLOBALS['ec_in_task']) && $e && in_array($e['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR, E_CORE_ERROR], true)) {
            if (! headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode(['ok' => false, 'error' => 'PHP-Fehler: '.$e['message'].' ('.basename($e['file']).':'.$e['line'].'). Mögliche Ursache: zu wenig Speicher oder Zeit im PHP-Profil.', 'log' => $GLOBALS['ec_log']], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        } elseif ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR, E_CORE_ERROR], true) && empty($GLOBALS['ec_in_task'])) {
            if (! headers_sent()) {
                header('Content-Type: text/html; charset=utf-8');
            }
            echo '<div style="font:15px system-ui;margin:24px;padding:14px;border-left:4px solid #b42318;background:#fde8e6"><b>Das Programm ist abgestürzt:</b><br>'
                .htmlspecialchars($e['message'].' ('.basename($e['file']).':'.$e['line'].')', ENT_QUOTES, 'UTF-8')
                .'<br><br>Mögliche Ursachen: zu wenig Speicher oder Zeit im PHP-Profil, oder eine fehlende PHP-Erweiterung. Die Seite neu laden und es erneut versuchen.</div>';
        }
    });
}

/**
 * Seite, die eine Folge von Aufgaben abarbeitet (Balken und Konsole).
 *
 * @param list<array{0:string,1:string,2:int}> $tasks Name, Beschriftung, Gewicht
 */
function runner_page(string $title, int $step, string $heading, array $tasks, string $doneUrl, ?string $abortUrl): never
{
    $js = (fn ($v) => json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo page_head($title, $step)
        .'<div class="card"><h2 id="ttl">'.h($heading).' …</h2><div class="bar"><div id="bar"></div></div><p class="hint" id="lbl">Starte …</p><div id="con" role="log" aria-live="polite"></div><div id="res"></div>'
        .'<noscript><p class="bad">Diese Seite braucht JavaScript.</p></noscript></div>'
        .'<script>(function(){'
        .'var T='.$js(array_map(fn ($t) => ['name' => $t[0], 'label' => $t[1], 'w' => $t[2]], $tasks)).',CSRF='.$js(csrf()).',DONE='.$js($doneUrl).',ABORT='.$js($abortUrl).';'
        .'var con=document.getElementById("con"),bar=document.getElementById("bar"),lbl=document.getElementById("lbl"),res=document.getElementById("res");'
        .'function log(t,c){var d=document.createElement("div");d.textContent=t;if(c)d.className=c;con.appendChild(d);con.scrollTop=con.scrollHeight;}'
        .'function setBar(p){bar.style.width=Math.max(0,Math.min(100,p))+"%";}'
        .'function sleep(ms){return new Promise(function(r){setTimeout(r,ms);});}'
        .'function fail(m){log("FEHLER: "+m,"bad");bar.style.background="#b42318";lbl.textContent="Abgebrochen";'
        .'res.innerHTML="<div class=\"err\"></div><a class=\"btn\" href=\"#\" id=\"retry\">Erneut versuchen</a> <a class=\"btn sec\" id=\"back\"></a>";'
        .'res.querySelector(".err").textContent=m;document.getElementById("retry").onclick=function(e){e.preventDefault();location.reload();};'
        .'var b=document.getElementById("back");if(ABORT){b.href=ABORT;b.textContent="← Zurück";}else{b.remove();}}'
        .'async function post(task){var r=await fetch(location.pathname,{method:"POST",credentials:"same-origin",cache:"no-store",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:new URLSearchParams({csrf:CSRF,task:task}).toString()});'
        .'var t=await r.text();try{return JSON.parse(t);}catch(e){throw new Error("HTTP "+r.status+(r.status==504?" (Zeitüberschreitung)":""));}}'
        .'async function run(){var total=T.reduce(function(a,t){return a+t.w;},0),base=0;'
        .'for(var k=0;k<T.length;k++){var t=T[k];lbl.textContent=t.label;var fails=0;'
        .'for(;;){var j;try{j=await post(t.name);}catch(e){if(++fails>8){fail("Die Verbindung zum Server ist abgebrochen ("+e.message+").");return;}'
        .'log("… keine Antwort ("+e.message+"), neuer Versuch "+fails+" von 8","warn");await sleep(3000);continue;}'
        .'fails=0;(j.log||[]).forEach(function(l){log(l[0],l[1]);});'
        .'if(!j.ok){fail(j.error||"Unbekannter Fehler");return;}'
        .'if(j.label)lbl.textContent=j.label;setBar((base+t.w*(j.pct||0)/100)/total*100);if(j.done)break;}'
        .'base+=t.w;setBar(base/total*100);}'
        .'lbl.textContent="Fertig – weiter …";log("Fertig.","ok");setTimeout(function(){location.href=DONE;},700);}'
        .'run();})();</script></main></body></html>';
    exit;
}

register_task_shutdown();

// ------------------------------------------------------------------ Updater-Funktionen

function self_delete(string $dir): void
{
    @unlink($dir.'/'.EC_KEY_FILE);
    @unlink($dir.'/'.EC_AUTO_FILE);
    @unlink(__FILE__);
}

/** @return array<string,array<string,string>> */
function read_cnf(string $dir): array
{
    $f = $dir.'/easychurch.cnf';

    return is_file($f) ? (parse_ini_file($f, true, INI_SCANNER_RAW) ?: []) : [];
}

function env_value(string $dir, string $key): ?string
{
    if (is_file($dir.'/.env') && preg_match('/^'.preg_quote($key, '/').'=(.*)$/m', (string) file_get_contents($dir.'/.env'), $m)) {
        return trim($m[1], " \t\"'");
    }

    return null;
}

/** Repository und Token der Update-Prüfung: .env zuerst, sonst das ältere easychurch.cnf. @return array{0:string,1:?string} */
function update_settings(string $dir): array
{
    $env = env_read($dir.'/.env');
    $cnf = read_cnf($dir);
    $repo = trim((($env['EASYCHURCH_UPDATE_REPO'] ?? '') ?: (string) ($cnf['update']['repo'] ?? ''))) ?: EC_DEFAULT_REPO;
    $token = trim(trim((($env['EASYCHURCH_UPDATE_TOKEN'] ?? '') ?: (string) ($cnf['update']['token'] ?? ''))), " \t\"'") ?: null;

    return [$repo, $token];
}

/**
 * Ältere Installationen: Werte aus easychurch.cnf in die .env übernehmen und die cnf als easychurch-alt.cnf beiseitelegen.
 * Nur wenn die .env noch keine Datenbank-Angaben hat; vorhandene Werte der .env bleiben. Bei jedem Zweifel passiert nichts.
 */
function migrate_legacy_cnf(string $dir): void
{
    $cnfFile = $dir.'/easychurch.cnf';
    $envFile = $dir.'/.env';
    if (! is_file($cnfFile) || ! is_file($envFile) || ! is_writable($envFile) || ! is_writable($dir)) {
        return;
    }
    $env = env_read($envFile);
    $cnf = @parse_ini_file($cnfFile, true, INI_SCANNER_RAW);
    if (($env['DB_DATABASE'] ?? '') !== '' || ! is_array($cnf) || empty($cnf['database']['name']) || empty($cnf['database']['user'])) {
        return;
    }
    $v = fn (string $sec, string $k): string => trim((string) ($cnf[$sec][$k] ?? ''), " \t\"'");
    $map = ['DB_HOST' => $v('database', 'host'), 'DB_PORT' => $v('database', 'port'), 'DB_DATABASE' => $v('database', 'name'), 'DB_USERNAME' => $v('database', 'user'), 'DB_PASSWORD' => $v('database', 'password'),
        'EASYCHURCH_ADMIN_USER' => $v('site', 'admin_user'), 'EASYCHURCH_ADMIN_PASSWORD' => $v('site', 'admin_password'), 'EASYCHURCH_SITE_NAME' => $v('site', 'name'),
        'EASYCHURCH_UPDATE_REPO' => $v('update', 'repo'), 'EASYCHURCH_UPDATE_TOKEN' => $v('update', 'token'), 'EASYCHURCH_RESET_ON_DEPLOY' => $v('deploy', 'reset_on_deploy')];
    $text = (string) file_get_contents($envFile);
    $moved = [];
    foreach ($map as $k => $val) {
        if ($val === '' || ($env[$k] ?? '') !== '') {
            continue;   // nichts zu übernehmen, oder die .env hat den Wert schon
        }
        $text = set_env_line($text, $k, $val);
        $moved[] = $k;
    }
    if (@file_put_contents($envFile.'.tmp', $text) === false || ! @rename($envFile.'.tmp', $envFile)) {
        @unlink($envFile.'.tmp');
        tlog('Die Werte aus easychurch.cnf konnten nicht in die .env übernommen werden (Schreibrechte). Alles bleibt wie es war.', 'warn');

        return;
    }
    // Gegenprobe: liest die .env jetzt dieselben Zugangsdaten?
    $back = env_read($envFile);
    if (($back['DB_DATABASE'] ?? '') !== $v('database', 'name') || ($back['DB_USERNAME'] ?? '') !== $v('database', 'user') || ($back['DB_PASSWORD'] ?? '') !== $v('database', 'password')) {
        tlog('Die Übernahme in die .env hat die Zugangsdaten verändert – easychurch.cnf bleibt deshalb liegen.', 'warn');

        return;
    }
    @rename($cnfFile, $dir.'/easychurch-alt.cnf');
    tlog('Einstellungen aus easychurch.cnf in die .env übernommen ('.count($moved).' Werte). Die alte Datei liegt jetzt als easychurch-alt.cnf da und kann gelöscht werden.', 'ok');
}
/** Die installierte Anwendung im selben Prozess starten (mit ihrer eigenen .env und easychurch.cnf). */
function boot_installed(string $dir): Illuminate\Contracts\Console\Kernel
{
    chdir($dir);
    require_once $dir.'/vendor/autoload.php';
    $GLOBALS['ec_app'] = $app = require $dir.'/bootstrap/app.php';
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();

    return $kernel;
}

/** Ausgabe von Artisan-Befehlen zeilenweise in die Konsole der Seite. */
function line_output(): Symfony\Component\Console\Output\Output
{
    return new class extends Symfony\Component\Console\Output\Output
    {
        private string $buf = '';

        /** Laravel schreibt eine Migration in zwei Teilen (Name …, dann Zeit und DONE): erst bei Zeilenende melden. */
        protected function doWrite(string $message, bool $newline): void
        {
            $this->buf .= $message;
            if (! $newline) {
                return;
            }
            foreach (preg_split('/\R/', (string) preg_replace('/\e\[[0-9;]*m/', '', strip_tags($this->buf))) as $line) {
                $line = trim((string) preg_replace('/\s*\.{3,}\s*/', '  ', $line));
                if ($line !== '') {
                    tlog($line, str_ends_with($line, 'DONE') ? 'ok' : (str_ends_with($line, 'FAIL') ? 'bad' : ''));
                }
            }
            $this->buf = '';
        }
    };
}

function maintenance(string $dir, bool $on): void
{
    $file = $dir.'/storage/framework/down';
    if ($on) {
        // Fertige Seite als «template»: Laravel liefert sie aus, ohne Ansichten oder Datenbank zu brauchen (mitten im Update sicher)
        @file_put_contents($file, json_encode(['except' => [], 'redirect' => null, 'retry' => 60, 'refresh' => 60, 'secret' => null, 'status' => 503, 'template' => maintenance_page()]));
    } else {
        @unlink($file);
        @unlink($dir.'/storage/framework/maintenance.php');
    }
}

/** Wartungsseite während des Updates (gleiches Aussehen wie resources/views/errors/503.blade.php, ohne Name der Instanz). */
function maintenance_page(): string
{
    $css = '*{box-sizing:border-box}html,body{margin:0;min-height:100%}'
        .'body{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;font-family:system-ui,-apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#1f2933;'
        .'background:radial-gradient(1200px 600px at 10% -10%,#e0ecff 0%,transparent 60%),radial-gradient(900px 500px at 110% 110%,#fde8d7 0%,transparent 55%),#f5f7fa}'
        .'.mt-card{width:100%;max-width:520px;background:#fff;border-radius:18px;overflow:hidden;box-shadow:0 20px 50px -20px rgba(15,23,42,.35),0 2px 6px rgba(15,23,42,.06)}'
        .'.mt-head{background:#1f2a37;padding:22px 28px;display:flex;align-items:center;justify-content:center}.mt-head img{max-height:56px;max-width:240px}'
        .'.mt-body{padding:30px 32px 32px;text-align:center}'
        .'.mt-icon{width:68px;height:68px;margin:0 auto 16px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:#eef4ff;color:#2563eb;animation:mt-tilt 2.4s ease-in-out infinite}'
        .'h1{font-size:26px;line-height:1.25;margin:0 0 10px}.mt-lead{font-size:17px;line-height:1.55;margin:0;color:#334155}'
        .'.mt-small{font-size:14px;color:#64748b;margin:18px 0 0;display:flex;align-items:center;justify-content:center;gap:8px}'
        .'.mt-dot{width:8px;height:8px;border-radius:50%;background:#22c55e;flex:none;animation:mt-pulse 1.6s ease-in-out infinite}'
        .'@keyframes mt-tilt{0%,100%{transform:rotate(-8deg)}50%{transform:rotate(8deg)}}@keyframes mt-pulse{0%,100%{opacity:.35}50%{opacity:1}}'
        .'@media (prefers-reduced-motion:reduce){.mt-icon,.mt-dot{animation:none}}'
        .'@media (prefers-color-scheme:dark){body{color:#e5e7eb;background:radial-gradient(1200px 600px at 10% -10%,#1e293b 0%,transparent 60%),#0f172a}'
        .'.mt-card{background:#111827}.mt-head{background:#0b1220}.mt-lead{color:#cbd5e1}.mt-small{color:#94a3b8}.mt-icon{background:#1e3a8a;color:#bfdbfe}}';
    $icon = '<svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>';

    return '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        .'<meta http-equiv="refresh" content="60"><meta name="robots" content="noindex"><title>Wartungsarbeiten</title><style>'.$css.'</style></head><body>'
        .'<main class="mt-card"><header class="mt-head"><img src="data:image/webp;base64,'.EC_LOGO.'" alt="easychurch"></header><div class="mt-body">'
        .'<div class="mt-icon" aria-hidden="true">'.$icon.'</div><h1>Wir sind gleich wieder da</h1>'
        .'<p class="mt-lead">Wir verbessern gerade diese Webseite für dich. Deshalb ist sie für einen Moment nicht erreichbar.</p>'
        .'<p class="mt-small"><span class="mt-dot"></span> Die Seite lädt automatisch neu, sobald wir fertig sind. Danke für deine Geduld!</p>'
        .'</div></main></body></html>';
}

/** Datenbank-Sicherung als reine SQL-Datei (ohne zlib) über die gestartete Anwendung. @return string Dateiname */
function plain_sql_backup(string $dir): string
{
    @mkdir($dir.'/storage/app/backups', 0775, true);
    $name = 'pre-update-'.date('Y-m-d-His').'.sql';
    $f = fopen($dir.'/storage/app/backups/'.$name, 'wb');
    $pdo = \Illuminate\Support\Facades\DB::connection()->getPdo();
    fwrite($f, "-- easychurch Backup {$name}\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
    foreach (\Illuminate\Support\Facades\Schema::getTables() as $t) {
        $table = $t['name'];
        $create = (array) \Illuminate\Support\Facades\DB::selectOne("SHOW CREATE TABLE `{$table}`");
        fwrite($f, "DROP TABLE IF EXISTS `{$table}`;\n".array_values($create)[1].";\n\n");
        foreach (\Illuminate\Support\Facades\DB::table($table)->cursor() as $row) {
            fwrite($f, "INSERT INTO `{$table}` VALUES (".implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), (array) $row)).");\n");
        }
        fwrite($f, "\n");
    }
    fwrite($f, "SET FOREIGN_KEY_CHECKS=1;\n");
    fclose($f);

    return $name;
}

/** Dateien austauschen; alte Version nach $backup verschieben. Bei Fehler zurückrollen. @return string Fehlertext oder '' */
function swap_files(string $dir, string $new, string $backup): string
{
    $protected = ['.env', 'easychurch.cnf', '.kooldb.cnf', 'storage', 'plugins', 'plugin-data', 'easychurch-updater.php', 'easychurch-updater.key.php', 'easychurch-updater.auto.php', 'easychurch-installer.php'];
    @mkdir($backup, 0775, true);
    $done = [];
    try {
        foreach (array_diff(scandir($new) ?: [], ['.', '..']) as $e) {
            if (in_array($e, $protected, true)) {
                continue;
            }
            $old = $dir.'/'.$e;
            if (file_exists($old) || is_link($old)) {
                if (! @rename($old, $backup.'/'.$e)) {
                    throw new RuntimeException("Nicht verschiebbar: {$e} (Schreibrechte?)");
                }
            }
            $done[] = $e;
            if (! @rename($new.'/'.$e, $old)) {
                throw new RuntimeException("Nicht einspielbar: {$e}");
            }
            if ($e === 'public' && is_dir($backup.'/public/uploads')) {
                if (is_dir($old.'/uploads')) {
                    rrmdir($old.'/uploads');
                }
                @rename($backup.'/public/uploads', $old.'/uploads');
            }
        }
        foreach (['storage/logs', 'storage/app/backups', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'bootstrap/cache', 'public/uploads'] as $d) {
            @mkdir($dir.'/'.$d, 0775, true);
        }

        return '';
    } catch (Throwable $ex) {
        foreach (array_reverse($done) as $e) {
            $cur = $dir.'/'.$e;
            if ($e === 'public' && is_dir($cur.'/uploads') && ! is_dir($backup.'/public/uploads')) {
                @mkdir($backup.'/public', 0775, true);
                @rename($cur.'/uploads', $backup.'/public/uploads');
            }
            if (file_exists($cur) && file_exists($backup.'/'.$e)) {
                rrmdir($cur);
            }
            if (file_exists($backup.'/'.$e)) {
                @rename($backup.'/'.$e, $cur);
            }
        }

        return $ex->getMessage().' – die alte Version wurde wiederhergestellt.';
    }
}

/** Folgen von Aufgaben: Überschrift, Schritt, Aufgaben (Name, Beschriftung, Gewicht). */
function runner_def(): array
{
    return ['Update läuft', 2, [['down', 'Wartungsmodus einschalten', 1], ['backup', 'Datenbank sichern', 10], ['fetch', 'Release ermitteln', 2], ['download', 'Release herunterladen', 28], ['verify', 'Prüfsumme prüfen', 3],
        ['extract', 'Dateien auslegen', 25], ['swap', 'Dateien austauschen', 4], ['migrate', 'Datenbank aktualisieren', 22], ['finish', 'Abschliessen', 5]]];
}

function run_update_task(string $task, string $dir, array &$S): never
{
    $GLOBALS['ec_in_task'] = true;
    $tmpDir = $dir.'/storage/app/update-tmp';
    $zip = $tmpDir.'/release.zip';
    $new = $tmpDir.'/new';
    [$repo, $token] = update_settings($dir);
    $upd = $S['upd'] ?? [];
    try {
        switch ($task) {
            case 'down':
                @mkdir($new, 0775, true);
                maintenance($dir, true);
                tlog('Wartungsmodus ist eingeschaltet.', 'ok');
                task_ok(100, true);

            case 'backup':
                if (! empty($upd['backup'])) {
                    task_ok(100, true);
                }
                $kernel = boot_installed($dir);
                $out = line_output();
                if (! function_exists('gzopen')) {
                    // PHP ohne zlib: das Backup der installierten (älteren) Version braucht gzip. Deshalb hier eine reine SQL-Sicherung; die neue Version kann das selbst.
                    tlog('PHP-Erweiterung zlib fehlt (in Web Station unter Skriptsprache → PHP-Profil → Erweiterungen aktivieren). Die Sicherung wird als reine SQL-Datei geschrieben.', 'warn');
                    plain_sql_backup($dir);
                } elseif ($kernel->call('easychurch:backup', ['kind' => 'pre-update'], $out) !== 0) {
                    task_fail('Das Datenbank-Backup ist fehlgeschlagen.');
                }
                $backups = glob($dir.'/storage/app/backups/pre-update-*.sql{,.gz}', GLOB_BRACE) ?: [];
                rsort($backups);
                $S['upd']['backup'] = $backups ? basename($backups[0]) : '(nicht gefunden)';
                tlog('Backup: '.$S['upd']['backup'], 'ok');
                task_ok(100, true);

            case 'fetch':
                [$rel, $e] = latest_release($repo, $token);
                if ($e) {
                    task_fail($e);
                }
                if (! $rel['sha']) {
                    task_fail('Das Release enthält keine Prüfsumme (.sha256).');
                }
                [$ss, $sb] = http_get($rel['sha'], $token, 'application/octet-stream');
                $want = strtolower(substr(trim($sb), 0, 64));
                if ($ss !== 200 || ! preg_match('/^[0-9a-f]{64}$/', $want)) {
                    task_fail('Die Prüfsumme konnte nicht gelesen werden (Status '.$ss.').');
                }
                if (($S['rel']['version'] ?? null) !== $rel['version']) {
                    @unlink($zip);
                    $S['ex_i'] = 0;
                    $S['dl_stall'] = 0;
                }
                $S['rel'] = $rel + ['sha256' => $want];
                tlog('Version '.$rel['version'].' gefunden ('.($rel['size'] ? round($rel['size'] / 1048576, 1).' MB' : 'Grösse unbekannt').')', 'ok');
                task_ok(100, true);

            case 'download':
                $rel = $S['rel'] ?? task_fail('Release unbekannt – bitte «Erneut versuchen».');
                $size = (int) $rel['size'];
                $have = is_file($zip) ? (int) filesize($zip) : 0;
                if ($size > 0 && $have >= $size) {
                    task_ok(100, true);
                }
                @mkdir($tmpDir, 0775, true);
                $r = http_download($rel['zip'], $token, $zip, $have, budget());
                if ($r['status'] >= 400) {
                    task_fail('Download fehlgeschlagen (Status '.$r['status'].').');
                }
                if ($r['errno'] !== 0 && $r['errno'] !== 28) {
                    task_fail('Download unterbrochen: '.$r['error']);
                }
                $now = $r['size'];
                $S['dl_stall'] = $now <= $have ? ($S['dl_stall'] ?? 0) + 1 : 0;
                if (($S['dl_stall'] ?? 0) >= 4) {
                    task_fail('Der Download kommt nicht voran (Status '.$r['status'].').');
                }
                $done = $size > 0 ? $now >= $size : $r['errno'] === 0;
                tlog(sprintf('%.1f%s MB heruntergeladen', $now / 1048576, $size ? ' von '.sprintf('%.1f', $size / 1048576) : ''));
                task_ok($size ? 100 * $now / $size : ($done ? 100 : 50), $done);

            case 'verify':
                if (! is_file($zip)) {
                    task_fail('Das heruntergeladene Archiv fehlt – bitte «Erneut versuchen».');
                }
                if (! hash_equals((string) ($S['rel']['sha256'] ?? ''), hash_file('sha256', $zip))) {
                    @unlink($zip);
                    $S['ex_i'] = 0;
                    task_fail('Die Prüfsumme stimmt nicht – der Download war beschädigt. «Erneut versuchen» lädt die Datei neu.');
                }
                tlog('Prüfsumme stimmt überein.', 'ok');
                task_ok(100, true);

            case 'extract':
                @mkdir($new, 0775, true);
                $i = (int) ($S['ex_i'] ?? 0);
                $total = 0;
                if ($err = extract_batch($zip, $new, $i, microtime(true) + budget(), $total)) {
                    task_fail($err);
                }
                $S['ex_i'] = $i;
                $done = $i >= $total;
                if ($done && (! is_file($new.'/artisan') || ! is_file($new.'/VERSION'))) {
                    task_fail('Das Archiv enthält keine vollständige easychurch-Version.');
                }
                tlog($i.' von '.$total.' Dateien ausgelegt');
                task_ok(100 * $i / max(1, $total), $done);

            case 'swap':
                if (! empty($S['upd']['swapped'])) {
                    task_ok(100, true);
                }
                $installed = trim((string) file_get_contents($dir.'/VERSION'));
                $backupDir = $dir.'/storage/app/update-backup/'.$installed.'-'.date('Ymd-His');
                if ($sw = swap_files($dir, $new, $backupDir)) {
                    task_fail($sw);
                }
                $S['upd']['swapped'] = true;
                $S['upd']['files_backup'] = 'storage/app/update-backup/'.basename($backupDir);
                rrmdir($tmpDir);
                // nur die letzten zwei gesicherten Versionen behalten
                $old = glob($dir.'/storage/app/update-backup/*', GLOB_ONLYDIR) ?: [];
                sort($old);
                foreach (array_slice($old, 0, max(0, count($old) - 2)) as $o) {
                    rrmdir($o);
                }
                tlog('Die alte Version liegt gesichert in '.$S['upd']['files_backup'].'.', 'ok');
                task_ok(100, true);

            case 'migrate':
                if (function_exists('opcache_reset')) {
                    @opcache_reset();
                }
                $deadline = microtime(true) + budget();
                $kernel = boot_installed($dir);
                $files = glob($dir.'/database/migrations/*.php') ?: [];
                sort($files);
                $names = array_map(fn ($f) => basename($f, '.php'), $files);
                $db = $GLOBALS['ec_app']->make('db')->connection();
                $ran = $db->getSchemaBuilder()->hasTable('migrations') ? $db->table('migrations')->pluck('migration')->all() : [];
                $pending = array_values(array_diff($names, $ran));
                $total = max(1, count($names));
                $out = line_output();
                $n = 0;
                foreach ($pending as $name) {
                    if ($n > 0 && microtime(true) > $deadline) {
                        break;
                    }
                    if ($kernel->call('migrate', ['--force' => true, '--path' => 'database/migrations/'.$name.'.php'], $out) !== 0) {
                        tlog('Zurück zur alten Version: Dateien aus '.($S['upd']['files_backup'] ?? 'storage/app/update-backup/').' zurückkopieren und das Backup '.($S['upd']['backup'] ?? '').' (storage/app/backups/) einspielen.');
                        task_fail('Die Datenbank konnte nicht aktualisiert werden (siehe Ausgabe oben). easychurch bleibt im Wartungsmodus.');
                    }
                    $n++;
                }
                $left = count($pending) - $n;
                $pendingCount = count($pending);
                if ($pendingCount === 0) {
                    tlog('Die Datenbank ist auf dem neuesten Stand.', 'ok');
                }
                task_ok($pendingCount ? 100 * ($pendingCount - $left) / $pendingCount : 100, $left === 0, $pendingCount ? 'Datenbank aktualisieren: '.($pendingCount - $left).' von '.$pendingCount : '');

            case 'finish':
                migrate_legacy_cnf($dir);
                $kernel = boot_installed($dir);
                $kernel->call('optimize:clear', [], $out = line_output());
                maintenance($dir, false);
                $S['upd']['done'] = true;
                $S['upd']['to'] = trim((string) file_get_contents($dir.'/VERSION'));
                $S['runner'] = null;
                tlog('Wartungsmodus ist ausgeschaltet.', 'ok');
                task_ok(100, true);

            default:
                task_fail('Unbekannte Aufgabe: '.$task);
        }
    } catch (Throwable $e) {
        task_fail($e->getMessage());
    }
}

// ------------------------------------------------------------------ Schutz

if (! is_file($dir.'/artisan') || ! is_file($dir.'/.env') || ! is_file($dir.'/VERSION')) {
    page('Keine Installation', 0, '<div class="card"><h2>Hier ist kein easychurch installiert</h2><p>Der Updater muss im Ordner von easychurch liegen (dort, wo <code>artisan</code>, <code>.env</code> und <code>VERSION</code> liegen).</p></div>');
}

$keyFile = $dir.'/'.EC_KEY_FILE;
if (! is_file($keyFile)) {
    $k = bin2hex(random_bytes(12));
    if (@file_put_contents($keyFile, "<?php /* easychurch Updater-Schlüssel */\nreturn '{$k}';\n") === false) {
        page('Ordner nicht beschreibbar', 0, '<div class="card"><h2>Der Ordner ist nicht beschreibbar</h2><p>Der Webserver-Benutzer muss in <code>'.h($dir).'</code> schreiben dürfen.</p></div>');
    }
}
$expectedKey = (string) (include $keyFile);

// Der Fortschritt in der Sitzung gehört zu genau diesem Lauf (= dieser Schlüsseldatei). Stammt er von einem früheren Versuch,
// wird alles verworfen, auch die Anmeldung: Ein neuer Lauf beginnt immer bei null und verlangt den Schlüssel.
if (($S['run'] ?? null) !== hash('sha256', $expectedKey)) {
    $S = ['run' => hash('sha256', $expectedKey)];
}

// Anmeldung aus der Anwendung: Administration → System → «Jetzt aktualisieren» legt ein Einmal-Token ab und leitet mit ?auto=… hierher
if (empty($S['auth']) && isset($_GET['auto']) && is_file($dir.'/'.EC_AUTO_FILE)) {
    $a = (array) (include $dir.'/'.EC_AUTO_FILE);
    @unlink($dir.'/'.EC_AUTO_FILE);   // gilt nur einmal
    if ((int) ($a['exp'] ?? 0) >= time() && hash_equals((string) ($a['hash'] ?? ''), hash('sha256', (string) $_GET['auto']))) {
        $S['auth'] = true;
        redirect($_SERVER['SCRIPT_NAME']);
    }
}

if (empty($S['auth'])) {
    $e = null;
    if (($_POST['action'] ?? '') === 'auth') {
        if (hash_equals($expectedKey, trim((string) ($_POST['key'] ?? '')))) {
            $S['auth'] = true;
            redirect($_SERVER['SCRIPT_NAME']);
        }
        $e = 'Der Schlüssel stimmt nicht.';
    }
    if (isset($_POST['task'])) {
        task_reply(['ok' => false, 'error' => 'Die Sitzung ist abgelaufen. Bitte die Seite neu laden und den Schlüssel erneut eingeben.']);
    }
    page('Anmelden', 0, '<div class="card"><h2>Zugang zum Updater</h2><p>Öffne die Datei <code>'.h(EC_KEY_FILE).'</code> in diesem Ordner (Synology: File Station oder SSH) und trage den Schlüssel ein.</p>'
        .err_box($e).form_open('auth').'<label>Schlüssel</label><input type="text" name="key" autocomplete="off" autofocus><button class="btn">Weiter</button></form></div>');
}

// ------------------------------------------------------------------ Ablauf

$installed = trim((string) file_get_contents($dir.'/VERSION'));
[$repo, $token] = update_settings($dir);
$error = null;
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post && ! hash_equals(csrf(), (string) ($_POST['csrf'] ?? ''))) {
    if (isset($_POST['task'])) {
        task_reply(['ok' => false, 'error' => 'Die Sitzung ist abgelaufen. Bitte die Seite neu laden.']);
    }
    $post = false;
    $error = 'Die Sitzung ist abgelaufen. Bitte die Seite neu laden.';
}
if ($post && isset($_POST['task'])) {
    run_update_task((string) $_POST['task'], $dir, $S);
}
$action = $post ? (string) ($_POST['action'] ?? '') : '';

if ($action === 'finish') {
    $_SESSION = [];
    self_delete($dir);
    redirect(rtrim(str_replace('\\', '/', dirname((string) $_SERVER['SCRIPT_NAME'])), '/').'/admin/system');   // Ordner dieser Datei, auch wenn APP_URL noch den alten nennt
}

if (isset($_GET['abort']) && empty($S['upd']['swapped'])) {   // vor dem Austausch der Dateien: abbrechen und Wartungsmodus aufheben
    maintenance($dir, false);
    rrmdir($dir.'/storage/app/update-tmp');
    $S['runner'] = null;
    $S['upd'] = null;
    redirect($_SERVER['SCRIPT_NAME']);
}

if ($action === 'update') {
    [$rel, $relErr] = latest_release($repo, $token);
    if ($rel && version_compare($rel['version'], $installed, '>')) {
        $S['upd'] = ['from' => $installed, 'to' => $rel['version']];
        $S['rel'] = null;
        $S['ex_i'] = 0;
        $S['dl_stall'] = 0;
        $S['runner'] = 'update';
        redirect($_SERVER['SCRIPT_NAME']);
    }
    $error = $relErr ?: 'Es ist keine neuere Version verfügbar.';
}

if (! empty($S['runner'])) {
    [$heading, $rstep, $tasks] = runner_def();
    runner_page($heading, $rstep, $heading, $tasks, $_SERVER['SCRIPT_NAME'], empty($S['upd']['swapped']) ? $_SERVER['SCRIPT_NAME'].'?abort=1' : null);
}

if (! empty($S['upd']['done'])) {
    $info = $S['upd'];
    page('Fertig', 3, '<div class="card"><h2>Update abgeschlossen ✓</h2><p>easychurch läuft jetzt in Version <b>'.h((string) $info['to']).'</b> (vorher '.h((string) $info['from']).').</p>'
        .'<p class="hint">Die vorherige Version liegt gesichert in <code>'.h((string) ($info['files_backup'] ?? 'storage/app/update-backup/')).'</code>, das Datenbank-Backup unter Administration → System (<code>'.h((string) ($info['backup'] ?? '')).'</code>).</p>'
        .form_open('finish').'<button class="btn">Updater löschen und zu easychurch →</button></form></div>');
}

[$rel, $relErr] = latest_release($repo, $token);
$newer = $rel && version_compare($rel['version'], $installed, '>');
$body = err_box($error ?: $relErr).'<div class="card"><h2>Update</h2><table>'
    .'<tr><td>Installiert</td><td><b>'.h($installed).'</b></td></tr>'
    .'<tr><td>Neueste Version</td><td><b>'.h($rel['version'] ?? '–').'</b></td></tr><tr><td>Quelle</td><td>'.h($repo).'</td></tr></table>';
if ($rel && $newer) {
    $body .= '<p>Eine neuere Version ist verfügbar. Beim Update ist easychurch kurz im Wartungsmodus. Vorher wird ein Datenbank-Backup erstellt, die alte Version bleibt gesichert. Der Fortschritt wird angezeigt.</p>'
        .form_open('update').'<button class="btn">Auf Version '.h($rel['version']).' aktualisieren →</button></form>';
} elseif ($rel) {
    $body .= '<p class="ok">✓ easychurch ist auf dem neuesten Stand.</p>'.form_open('finish').'<button class="btn sec">Updater löschen</button></form>';
}
page('Update', 1, $body.'</div>');
