<?php
/**
 * easychurch-bootstrap – index.php zum Einrichten von easychurch.
 *
 * Diese Datei als index.php in den Ordner legen, in dem easychurch laufen soll (z. B. /volume1/web/easychurch/),
 * und den Ordner im Browser aufrufen. Sie lädt den Installer (easychurch-installer.php) vom neuesten Release
 * auf GitHub herunter und startet ihn. Nach der Installation löscht sie sich selbst.
 *
 * GitHub-Token (nur bei privatem Repository nötig):
 *   Trage das Token unten bei EC_TOKEN ein, BEVOR du die Datei auf den Server legst – in DEINER Kopie, nicht im Repository.
 *   Die Version im Repository hat das Feld absichtlich leer: Ein Token im Git-Verlauf wäre dauerhaft lesbar.
 *   Ohne Eintrag fragt die Seite nach dem Token. Fine-grained Token, nur für dieses Repository,
 *   Berechtigung «Contents: Read-only».
 */

declare(strict_types=1);

const EC_BOOTSTRAP = 'easychurch-bootstrap';
const EC_REPO = 'easychurch-ch/easychurch';
const EC_TOKEN = '';   // <- hier das GitHub-Token eintragen (nur in deiner lokalen Kopie)
const EC_INSTALLER = 'easychurch-installer.php';
const EC_LOGO = 'UklGRnoXAABXRUJQVlA4WAoAAAAQAAAAvwAAvwAAQUxQSJcFAAABoK0AkOIIakIIYQjDahjO3d3d3d3dbyWcu7u7ywe4uzwt+nTuriGsEYYQhqEoYt091dV1fhcRECRJktrkLMuNhhFGl1+gxI//8ZfLFUth38BQuRxF5aizXTuiZaIoWmaZ9vJ2Gp0HKC+z3HLLtDNZrhPLRMss15VHey7qSqDcTm8gDAo5vwSbnHDrUxNfV5fiZpICpM4jadQXvp986s5TNgt8UNzuxol6CkwjXZq4cYcia/ldHq+mwD1qj++U52pg7PMUvIj005E+joZuXACPonrtEDeFyhx4FnMXBaxsMQsexoc7MLrXXdsELyO5O2BilekUfI3ZVVjYqQoeR20PBo6KwetoHOfcCQl4Hslpjh3TBO8jOcGpPRogQDT3c2idGogQSxs4E74PQsTHoStPghjxqCN7pXJId3Gi9DkIEp8GLlwGosRlLj5nzDGB7WBhoUzvKi5TbMC19N9t/Mpj4ORX8tVHgTTgGGrvMcGqTedorZTII1mN1jkA8sxeQus1ibxF+01BTaAB5gJKG6USSbch/bgHXDBrp1C6WSa3UnpGJi9QmnT8Pkt7JM0Ei01nKX+S+tqdjAGuL4LvCV/58zWe3F/FCwXCl50lmdQDwjftdXcD7xaHhGLeQErgPYcLeh5FW0fQ1MqtBiner5u/3+I//Bp/+DXl1/enexP8Qw/RCBE92q1Yd3k8fZFM3E80SDm/Vu2hfIyfLqxq6Mlid9AEraBkHSINRHf6KDkbMs5rJzzAYMgKkT33g5nVAtYCSrbPqZntBGcxkwEwc0OZgI5ddZwKebJ4Im1kypRv526wlC1ZDxFfhBkS0jXhgKY0LDaIWb1vIX8pZDJRLzHrdOdsNdDXnZtinRKXT7ZINCMQAFKNPma/uyGvxu99o094doH8YtLFPgmlF4csZ0CmrkgCfeyYErtD4XXOkwwKtZuGsZzminRnY1FLG17+7tPF7j2gtrDGIyH21smNEq8DGd50d+ph0L2fZrss/0GCPBVjwmmqf2zRF9i6ikIAyFQBXUJ2vH3dBFefXNmLMx/Rolr2A8E1oMvbo870ZQGf8GqG+Trksjh7A6uB0Y+9HnxuZX25di3w7HcHng8jPQC0MyAZdt/b/FUhlF6zT3yUu8VSdZTkX/wHFemM/MzvgFDwTWw+5PVkgFrGj1FoliElRNKOEcMp67NCRENmVtClkJy5PKCHFnpSsJOpOkzVzdBw7joIhmtCczjItMhdF5eczVj8Xem/sDGg+T4E0QzJkHbWTKUylJCWxVmRcfO7uUUlUEN/4j3bZWDK25QOdqfASX7OqHNWdkzl0pQCMfOzrTuN7nSI2lKRTu5n0DVdhSwB9majzwoyhj4xSj/n6Kj3wdj052VkqoExpQzbOPEhpdcMT5P1al0dLZiSIAvErLu+pgjdbydDIogUCDfN4l5KZ1mcDd15myrVyYCRMyhtkoK7QASukW5FKVgSaICFgJJ6r1MBabymSF3Q9RckjHNorZIAoDTf2qxES70D4sRrithR4kgPolb8tvuvSA5fFqip83pfBFGITSuKXPizLH4M6akzZBmdoBwoTLebGCbzLqgNGu0mhHgd5SYu6HolF6FdpBzJPyeFl/KuqL73ZVj06YByF2tUJVBbR7mMjWrtSc/NbaLcxmZzPTt4a2Eb5To2+trv9u0myn1Ekz6vnFxOcYjg4bQ94aX03qJiEvv8DF7Gr3spPjH0aOKf5PEhxSq2eC31bK83NlPsYqd3PJpI3thBsYy17v3Vj+1/vHMdxTYKuz34Lffdf3xyj4LiHbk1TnhwtpawvFirkw+fsk5e+RH58nq7HHTMKWeMjHXFyMjIWKXSTqCTRyeDrjinUqm0M+pKpFLpbHfOOeeMndPZr1LpZNNJ7Jx2P3LWKYftsUGUV//LGQoAVlA4ILwRAACwTwCdASrAAMAAPj0ai0SiIaomJdYqkUAHiWZu3/O/e55GzAD8AIEA/AC6viE+6fir3I4KvI/ix+SXzDWD+8/gr92v931SaZPV/2//T/3X9xv8b8Ev8X7W/MC/S3/F/4D+7/rv8O37Ae5n+Z/871AfyP+uf9j/Ce8L/eP1u9w/9w/vX/A9wD+1f4z/2+1J/jPYW9AT+U/4T1bf9r+2/wU/1T/Xfs98Cn9D/v3/q9gD0AOnf4yfhL4af2f8gP3I7ZXwb7RZw360fe/yE/L3oN4AX4p/FP6z+QH5pco0AD8h/l/94/Mz+6ftv0nfWT/GfjN9AH6g/6/kEKAH8n/sP+c+5f6Wf4v/q/3j80Pa/+c/3z/jf4z4CP5P/Uf9h/c/3k/yf/////3d+wf9yPY4/ZT/5sZJl2WgVHCJNEJ1V5aEpHLz8PGmEsxnIrwt5Xoa+0+EmK/eVEAYMj6RK0+bcK0zM9z4CJVCv3j+7zbp4/ln7JGCkWQ3SN8LtG795NYzRDY/LF2CMUKrZsCjCVdMB86G5f59G3fcbnU66oNz/1nIfizZAFFz4tt+qmYO9pk7wbDcL59WSjRpjj5H6AFv0g6PKWxndIVrPwYHrM5qZ53E6i/jpJcWI7ZNsv62gT8ykBvExMr01QjhjDsqgsmeMqn6EM9AXj/Ome2pcjV2bDS3hdL492nRQiLtm0YyTmo56Vb/falkFAJ/H1uGfE0Fq7IU9UIj7QehIaj+xMosyo5DMg5VrEFnV6HcZn6I6LMsaRgdRggZIoQ9ctcI6KTsKMwRrJs5rlTTQptV49g/j3voYiqlMNT4sUCIqEy4GPacfqcwIf/+sVSDXp6Q1tykmmwRBojFxDAAAP7+7qoAAQXQG+IA+2eumRSjR9FynvmdzBZs/Z/+HObSL9/vsUX1mVS5DEkrfmVwvqLnZ7d+dpoqJZU2n/W7LkkBxmlsZFRyOpjcBt2BYkCxs5M/JYFHs5Lx55rfq3JZkUUkvrexbjZ9ipmgzO9dmycAtTaFOFlsTuarVR8VhgpMAc+gHCSJ4qbN+ClT7xuwRiDzSjcRKV1/MQn/pjS/Tq8yv91XRt9D29zuZrm8My4baMFvi86Vk8kcptGWheCADLSQjdfY1wUFuNz33L/zb/pwXSaBGmIttqJJU56tiXR+JSRdiKBaXaWB9W0xWP4SxirxrrFUF4prhtMuPdWxRSqHit1jyHCFbAfEgP4AVTgyad4BFAtALraXOXx3N/cahtwWTJzfB0WJ9kaHPZ99n0Q4MiiXL/TZhrlYGLQj5dDxY/GxvJDUDuI2tIwfrbE++cAMw+yeX4ATRDD7uDPYDjLflyS9/Z4oVtSTOt9PEiL2WmJrBkhLqwHQ0P24ZXOvxMp4opSnZQAbPnyeJka+/6Dl2mCo9+SBEtt4+0B6mJUTH7YMs/RFWJ87E/M9EYKQdo/bWCMszERJdlTcUm6vnHYa0vBTmGWeD83y8XuFj66PcDXK95V6GwhH6facIy4Fd+y2MTzxzvZ86R925Cxu1nfnkU3pZOxE8eR1/RFjrCiXHbF96Nk6utBXJ7FPK1tEawPp9x/kNlQfLodAFYAnem3jnenzZkeXfkCsXqrbyaQxp6STVGWTVw9it4UUQej1lIyKTgzUlzQ3Fvye6f+duufUCYyDRFwxm99vig0jPt20AGsrSTTiHRaTN433NM7fk6fsZJRDblAvdGmUFT1gueotItbMMDunmaiyE47ICQEVqSR+dJslVnAcPoZ3a1tJZGaeph7pD6UKgFCxd7nv/VHMmq131nA0gO1cM/vXAXr92W3//1SiXNGF66xMplPyjVYsPZ//xiH8qaVvv4ubArbqLjBh6gLX+ZMVF/yf6hoXcA7rdeLZuleUcL2aUSBL+THgoJ0o6QVTsc0sK6aIZgemCQaXC7iUwXXUJwB5wI9wlW5Hr9dfEnK2vxvnnZEHTMk8zXTwwjtiuROj5O6yD/NgqBmgrYWg6nwfB7HkoNdRSdo6rpq0rTi312WYXDGqcJpm3zNDGroZFVLPaB3Xf0QdleKatWRB44I5LtWvo5iVl9JHFKH6GsDV8jNFhYKhyYuntYnSkYqZpV3+Ib1WivLmFaOMSneFzLcaYIwAaS1ABKWFWNbeOYK9PY1YdKMLKK6aIdS2OxoqVa1XutV9BDQGMmujjBFDEiCJchkI0ZvRCzrBsmh8hTM7lu3zlnb1yCRfBNy5q5dI02CToae/3zLL0ev75er6+hnpyDk3I0oYH/2VsL63vmE+GGY6UpHhidHWkUSnqNwp2V0kIollDhFLL40RuaTIfavE+exO5NEIfEWr8NHmXupOI2uJyH2SdqP1njDlKf9fSCUo8T+Vxm/yIzyizUOQp+A5FrlYcmrQ99b2dRx3/bj9XC6rVWkVXcFsdmu/D5GgqfAJAuPp2oktsEO1n7m+GxPQw6Z4cD4n8LdCSsQmm3wN2EkuqXtAJJNgXG4EIfhPAsXOaHgqqHDrtzrKC+bsyGjiVgJPCr91Bsq2UzI+m+wuRZOreIV8QpLn9DlH7TCUuv5faaL+HtAPV51xU2D3hVrfff84+3R5bHy6ESBJs3SvNP+KGcWH/Zc3/wweIO0OkriJLGGmrBJYDexOevZQS6Frf4ltBieVoWcPNHBArHDK7x5Fr6AOVbw3+EVFHvwX089sgXO9P9Sx55dQ3IAk3MSg1YF1BsnmBtSbpsz+PF4xxVQoJz0+b+qnpZt06hKAyDyZxM48+9TojE14yjaONzCOsn1Z2ExVxpVh0FP/bY+GHezoOpXVf+nBstowvM/PNgSyOzhn7NjNbLmjfOjIiLGsfPJQQ8pzpxJFcBd54SKnwRz58fsKCcFn022R2nzniu5zpQr6kc+jlZXgC8UXZ/zvgQdm6s9+Biq3uhT9DFgdXEAgzdJNdiS0X1LTVyftI1mOF9z8bwTw8ZqpYvgkE0ksZCaitKOdpiVoHso/CGgT55Dfp5fk72wCqhIc24sOLmywaxu58EyH3qrAZlFA/B5wl4JWYfDRk08NQs8kpHpusfe8u1XfeymFa/PDUo5QEXXEmsDU7vekHUyaoJv7+f2t8haMeCFQO+IUh/4T/Eswb5X7GvgwIgHPllo3WuvLMUOgbQflSG8XcK/LWYSRCZbX14TNToYr8Oc5cQoIO8xF8gVYgHktOzGblKo2Mp4aIXXdDGUJNyMi1UQz6W/dGHmfAG+gHVlmfQo62hQJ8EwnNAEy/dYO624A16dkz+7AqNK4eGHG40rfUsq77AhSiAFw563fH/Bas7rcYy3t+pWercAF8Q8Yx0ZDNJOyGISTEDB0yYgqpS8+Z8QX1+TJz/+5TuG8HwRj/NXAdoNBQTaHzUi53wI0X+768exhAI6nVXUh648ZGvdRaLfYY0sm3zf6UyTrEXUJOEH/lC6G3rLvvA5D2DBCcA3E3XsshJaokAPd8lW6FUVqD+JRwf8RGnkW++M5u6gYo6RQinAuHQ4mFxjsVFhaMDp+aGw9IYC/+8xcrznVYooxzmPOX4qwzdyUZnb6vjNadO85NwrUPqmND2HXT+TlTmPBYYlfPkInq/ASbZLS1ilv3aRY8UBBpEl+OVqLFQzr6wxJ/V9G+IrVgt/wCSeP6+HTHfAgfYvXhU99X8Xr2S/VdmN7ODnD8YnxI/6AH7AmIaV0Uv5Lnhe8PcxGyjTkCVQhoRomfIkuq5JfRs5gyNpzEvTxtDo79YLctnAgkcZ1r/974oh2oNm1BnaKIdNNt7m+TLZSnKrcy0PadY94ejDl3QwY7fM9dJ0zMCJixRiYNLZSI6hsdsVckSFXp9he/pwvVglIty7kPzU1cbpn7emurm0JwIpPwg6IptS4rbtufP6Mr1BucHdqcKGS2OIn5iAzfyBFCY54Oc9wCIkMKVvH0Gehe16L7TjVA0zSxTswq55SILAc7qstZ7TP9bXKeFNWsBHpoSamkHtztSz3PipXU3I/YjIg/7hVUwNWQopmfOXhmvtYehRa7zFbe61VtXvhpdG/TMI8xvtVVC8KJn+YZqdUzYOPciUszW4PDDHcDRO/e8+7v1yhrYZA2+f5HaaqA5bvv+tTU7udw+pXjYXVD/q+uXh6Ae8yKSy88rEbWB/exLmP+mvg7n0NRKXIHJiYFsxh4/Ru6B/jCA/s9sp/2lon3wUE7y5WZBm5REFhtmy1giV/IOfstlJaPT0CzbGF//rqxm3WuvR89K6k/jHKulfgmyiYYRDDhpPrBBFJsiLCZkv18bmGJWgSPbsd5X5wSzlOzd9Pl5SGtaOi0J692pP5Dql//6mhqBokTMasJv1T5swv96X9634r2xU3Rkr/9MIyWJ8Oylf66Mvwh6VCDHbmyc+wnDPUvP/Dcugif2Bl3wHhcV+eGL3t/SOEvhIWnU3o4Air4GQzcqa7Wn6iol1FpOozkf6VPHAH7QcKrJUlvzv40Gu+00AKGRSCl0USEfjHllPGlpcpu/WubX6MBq2PrL0nR9wqPdZalusCShn4tbAaxT2viRpclKPEsv7gckGrVqVY6RuuH4BIAVxOrVb4HbuKAoElNkSYwfOjxZ+g32wPx3GXbJEX5tT+s/YsUN5k8y+3ez7I25zhxm4JtGcCIBLQR9ILlVv8X2ypb6N1t+49JmHXhmy8UPW/iLcokV9BsOqUOOWs167o7PtBs8Z7bfrf3JezlZfQB+sztuW+/Ei0LxAN16zgudrB9KighkTrYsfxOZlDgHye2RXkmD+83UrsnCAppxxT+sb27sMEmwPOteD8nfwuPoTJI5C7rkp0jdDzhcprhkxXe+/TY4Fwn9xjQKahI1onBK5Soy1YnnqmMMRu6co5ELZHj2jERQN/u+s9hqDpbRZYq2W6tE+UZvFBhXEjkgkSUJMBh/zaIC64erDQGUrU1f//mfK3Y75tbqkchJc1gFbVz9zRcXPZE/c86bKvBts2DU94PDXz+rXuO7SbCfcasj0e3Vs/gdZbgaEe1GOwZhSJG2A3tiOTMNYmzhqXLFpW7fYVzlgExpA5AfiScbtG3xKNJyekJYE/NNbnRE2zh5oCQ9cBagJwskuA+8ngvinkR8Djr4gV5cijYE/L362oKPXxadANdywbFVxc90PMHylTU/8fogS5pSTrtdf4m1vVyQYSn/BCWZt0gInyW9OZ365rshgp8jPI6jWgdAE5nsnBhtSsdVLyvOUGYXliRiWLhq4E7iiRJe3MnCePeHFoLQOM7Xu4RwMvND5u+RGZT0E3j8DgDqr43LKZkHegT9okej481lUM2HsfSoRMuDft3Xt2iluIWNq31XI/+AxfmcDg24yY1ZV2mr0ODwzbLnh9/BPvRY0SYOdDu4940UUP5jeXii+HQ+16rnr37lNhBMrEM3v9HYfRvs1Lk1XjwPj2Mut+Pt4i0npYYmS7lpzTPp07fxno7nYBqgM5eXGkgtCZoyVwy/pkCNnTY70ikehbmW7NY9+RCWY3UzkPzX+rpJBgL7FEimEBm7SsUWoXi1q9QFAJnNLljqYQWxeORJl0KPYxUtorSnIrf8pj0DAug2kkGPSnK1A7mKgPBGCz+uKrUhOmDBhu34g+dpEvSHnsCy4vb2SP1URJ4w4BkXdPQfshRbm8AlgAHvwcfk+xe7RAheyugpNdViCy+Trh0fw0A0FlNx7NCUa00N2pZUdKb0HPVxKfUPz4h8SCcjcyblaTGaF/tSQD8eELeeWBHp1lUpjJoc7iAH+rZiH8oF1xQouW1ZmGNNrTznuNRdmyzcJZTPL0M/v3d4sR9LsLi6BgYwZJ/452xGNN9cf1WYrhC4DTv/+qZFR+Nj+6EIa51b634Lv69FrLV42bM0nP9PgGsaW7caVzONQGUi7nK6pJAQ6dyurwU6qXK3GTBmsBVwOsGDfRXYZOkLsOu0Us/01gPy8j4q9v7ScJHB1/1Ztl/mHG7y8s5J1kuM74zXnfAi451o/Lr+UstulIGr2GmpswTB58Zv9YP6ec9xqLs2WZ/GuC1rmwrAxIuHW3SmT9GXwjWgGE4mC0MJIJINqApjgdtVrw3da7H/v3aE1BUAAAAAAAAAAAAAAA';

$dir = __DIR__;
@set_time_limit(300);
@ini_set('display_errors', '0');
if (! @session_start()) {
    @session_save_path(sys_get_temp_dir());
    session_start();
}

function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function api_base(): string
{
    return rtrim((string) (getenv('EASYCHURCH_GITHUB_API') ?: 'https://api.github.com'), '/');
}

/** @return array{0:int,1:string,2:string} Status, Inhalt, Fehler */
function http_get(string $url, ?string $token, string $accept, ?string $dest = null): array
{
    $ch = curl_init($url);
    $headers = ['Accept: '.$accept, 'User-Agent: easychurch-bootstrap', 'X-GitHub-Api-Version: 2022-11-28'];
    if ($token) {
        $headers[] = 'Authorization: Bearer '.$token;
    }
    $fh = $dest ? fopen($dest, 'wb') : null;
    curl_setopt_array($ch, [CURLOPT_HTTPHEADER => $headers, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 120]);
    if ($fh) {
        curl_setopt($ch, CURLOPT_FILE, $fh);
    } else {
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    }
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($fh) {
        fclose($fh);
    }
    if ($token && in_array($status, [401, 403, 404], true)) {
        return http_get($url, null, $accept, $dest);   // öffentliches Repository: ohne Token nochmals
    }

    return [$status, $fh ? '' : (string) $body, $err];
}

function csrf(): string
{
    $_SESSION['ecb_csrf'] = $_SESSION['ecb_csrf'] ?? bin2hex(random_bytes(16));

    return $_SESSION['ecb_csrf'];
}

function page(string $body): never
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>easychurch einrichten</title>'
        .'<link rel="icon" href="data:image/webp;base64,'.EC_LOGO.'"><style>'
        .'body{font:15px/1.5 system-ui,sans-serif;background:#f3f5f7;color:#283241;margin:0}main{max-width:620px;margin:32px auto;padding:0 16px}'
        .'.head{display:flex;align-items:center;gap:16px;margin-bottom:6px}.head img{width:72px;height:72px}h1{font-size:24px;margin:0}.sub{color:#5b6674;margin:0}'
        .'.card{background:#fff;border-radius:12px;padding:22px;box-shadow:0 1px 4px #0002;margin:16px 0}h2{font-size:18px;margin:0 0 8px}'
        .'label{display:block;margin:12px 0 4px;font-weight:600}input[type=password],input[type=text]{width:100%;box-sizing:border-box;padding:9px;border:1px solid #b8c0c8;border-radius:8px;font:inherit}'
        .'.hint{font-size:13px;color:#5b6674;margin:4px 0 0}.btn{display:inline-block;margin-top:18px;padding:10px 18px;border:0;border-radius:8px;background:#367591;color:#fff;font:inherit;font-weight:600;cursor:pointer;text-decoration:none}'
        .'.btn.sec{background:#e3e8ec;color:#283241}table{width:100%;border-collapse:collapse}td{padding:5px 4px;border-bottom:1px solid #e3e8ec}'
        .'.ok{color:#2a7d3a;font-weight:600}.bad{color:#b42318;font-weight:600}.err{background:#fde8e6;border-left:4px solid #b42318;padding:10px 12px;border-radius:6px;margin:10px 0}code{background:#eef1f4;padding:1px 5px;border-radius:4px}'
        .'</style></head><body><main><div class="head"><img src="data:image/webp;base64,'.EC_LOGO.'" alt="easychurch"><div><h1>easychurch einrichten</h1><p class="sub">Gemeindeverwaltung – Installation in wenigen Schritten</p></div></div>'
        .$body.'</main></body></html>';
    exit;
}

// ------------------------------------------------------------------ bereits installiert?

if (is_file($dir.'/artisan') && is_file($dir.'/.env')) {
    if (@unlink(__FILE__)) {
        header('Location: '.rtrim(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')), '/\\').'/login');
        exit;
    }
    page('<div class="card"><h2>easychurch ist hier schon installiert</h2><p>Diese Datei (<code>index.php</code>) wird nicht mehr gebraucht und kann gelöscht werden.</p></div>');
}

// ------------------------------------------------------------------ Voraussetzungen

$checks = [
    ['PHP 8.2 oder neuer', PHP_VERSION_ID >= 80200, PHP_VERSION],
    ['PHP-Erweiterung curl (Download)', extension_loaded('curl'), extension_loaded('curl') ? 'vorhanden' : 'fehlt – im PHP-Profil aktivieren'],
    ['PHP-Erweiterung zip', extension_loaded('zip'), extension_loaded('zip') ? 'vorhanden' : 'fehlt – im PHP-Profil aktivieren'],
    ['Ordner beschreibbar', is_writable($dir), $dir],
];
$blocked = (bool) array_filter($checks, fn ($c) => ! $c[1]);

// ------------------------------------------------------------------ Installer herunterladen

$error = null;
$token = trim(EC_TOKEN) !== '' ? trim(EC_TOKEN) : trim((string) ($_SESSION['ecb_token'] ?? ''));
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post && ! hash_equals(csrf(), (string) ($_POST['csrf'] ?? ''))) {
    $post = false;
    $error = 'Die Sitzung ist abgelaufen. Bitte die Seite neu laden.';
}

if ($post && ! $blocked) {
    if (trim(EC_TOKEN) === '' && trim((string) ($_POST['token'] ?? '')) !== '') {
        $token = trim((string) $_POST['token']);
        $_SESSION['ecb_token'] = $token;
    }
    [$st, $body, $cerr] = http_get(api_base().'/repos/'.EC_REPO.'/releases/latest', $token ?: null, 'application/vnd.github+json');
    if ($cerr !== '') {
        $error = 'GitHub nicht erreichbar: '.$cerr;
    } elseif ($st === 404) {
        $error = 'Kein Release gefunden. Bei einem privaten Repository fehlt das Token oder es hat kein Leserecht («Contents: Read-only»).';
    } elseif ($st === 401 || $st === 403) {
        $error = 'GitHub hat den Zugriff abgelehnt (Status '.$st.'). Das Token ist ungültig, abgelaufen oder hat keine Berechtigung.';
    } elseif ($st !== 200) {
        $error = 'GitHub antwortete mit Status '.$st.'.';
    } else {
        $asset = null;
        foreach ((json_decode($body, true)['assets'] ?? []) as $a) {
            if (($a['name'] ?? '') === EC_INSTALLER) {
                $asset = $a;
            }
        }
        if (! $asset) {
            $error = 'Das neueste Release enthält die Datei '.EC_INSTALLER.' nicht.';
        } else {
            $tmp = $dir.'/'.EC_INSTALLER.'.tmp';
            [$ds, , $de] = http_get((string) ($asset['url'] ?? $asset['browser_download_url']), $token ?: null, 'application/octet-stream', $tmp);
            $code = $ds === 200 && is_file($tmp) ? (string) file_get_contents($tmp) : '';
            $valid = false;
            if ($code !== '' && str_starts_with($code, '<?php') && str_contains($code, 'easychurch-installer.php – Einzeldatei-Installer')) {
                try {
                    $valid = (bool) token_get_all($code, TOKEN_PARSE);
                } catch (Throwable) {
                    $valid = false;
                }
            }
            if (! $valid) {
                @unlink($tmp);
                $error = 'Der Download des Installers ist fehlgeschlagen (Status '.$ds.') '.$de;
            } elseif (! @rename($tmp, $dir.'/'.EC_INSTALLER)) {
                @unlink($tmp);
                $error = 'Der Installer konnte nicht gespeichert werden (Schreibrechte im Ordner?).';
            } else {
                $_SESSION['ec_boot'] = ['repo' => EC_REPO, 'token' => $token];   // der Installer übernimmt beides
                header('Location: '.EC_INSTALLER);
                exit;
            }
        }
    }
}

// ------------------------------------------------------------------ Anzeige

$rows = '';
foreach ($checks as [$label, $ok, $info]) {
    $rows .= '<tr><td>'.h($label).'</td><td class="'.($ok ? 'ok' : 'bad').'">'.($ok ? '✓' : '✗').'</td><td>'.h($info).'</td></tr>';
}
$haveToken = $token !== '';
$form = '<form method="post"><input type="hidden" name="csrf" value="'.h(csrf()).'">'
    .(trim(EC_TOKEN) === '' && ! $haveToken
        ? '<label>GitHub-Token</label><input type="password" name="token" autocomplete="off"><p class="hint">Nur bei privatem Repository. Fine-grained Token, nur für <code>'.h(EC_REPO).'</code>, Berechtigung «Contents: Read-only». Wird für diese Installation verwendet.</p>'
        : '<p class="ok">✓ GitHub-Token vorhanden.</p>')
    .'<button class="btn"'.($blocked ? ' disabled' : '').'>Installer herunterladen und starten →</button></form>';

page(($error ? '<div class="err" role="alert">'.nl2br(h($error)).'</div>' : '')
    .'<div class="card"><h2>So geht es weiter</h2><p>Diese Seite lädt den Installer von GitHub (<code>'.h(EC_REPO).'</code>) und startet ihn. Der Installer richtet die Datenbank ein, lädt easychurch und führt durch die Konfiguration.</p>'
    .'<table>'.$rows.'</table>'.($blocked ? '<p class="bad">Bitte zuerst die mit ✗ markierten Punkte beheben und die Seite neu laden.</p>' : '').'</div>'
    .'<div class="card">'.$form
    .(is_file($dir.'/'.EC_INSTALLER) ? '<p class="hint">Der Installer ist schon heruntergeladen: <a href="'.h(EC_INSTALLER).'">Installer öffnen</a></p>' : '').'</div>');
