-- Auswertung der kOOL-Felder, die easychurch nicht übernimmt (Prüfung durch das Sekretariat).
-- Nur lesend (SELECT), gegen die kOOL-Datenbank ausführen, z. B. in phpMyAdmin → Export als CSV.
-- Aktive Personen (deleted = 0), die in mindestens einem dieser Felder einen Wert haben.
-- Platzhalter in kOOL: '', '-', '0', '0000-00-00' gelten als leer.

SELECT
    l.id                                   AS `kOOL-ID`,
    l.vorname                              AS `Vorname`,
    l.nachname                             AS `Name`,
    l.email                                AS `E-Mail`,
    NULLIF(NULLIF(l.ZusatzFeld02, '-'), '') AS `ZF02 KindVonGemeinde`,
    NULLIF(NULLIF(l.ZusatzFeld04, '-'), '') AS `ZF04 VersandObjekteTemp`,
    NULLIF(NULLIF(l.ZusatzFeld11, '-'), '') AS `ZF11 EintrittVorher`,
    NULLIF(NULLIF(l.ZusatzFeld12, '-'), '') AS `ZF12 AustrittGrund`,
    NULLIF(NULLIF(l.ZusatzFeld15, '-'), '') AS `ZF15 PersonenZuordnungen`,
    NULLIF(NULLIF(l.ZusatzFeld16, '-'), '') AS `ZF16 Kindergruppe`,
    NULLIF(NULLIF(l.ZusatzFeld17, '-'), '') AS `ZF17 Instrumente`,
    NULLIF(NULLIF(l.ZusatzFeld18, '-'), '') AS `ZF18 MitarbeitBei`,
    NULLIF(NULLIF(l.ZusatzFeld19, '-'), '') AS `ZF19 LeiterBei`,
    NULLIF(NULLIF(l.ZusatzFeld20, '-'), '') AS `ZF20 LeiterStvBei`,
    NULLIF(NULLIF(l.kinder, '0'), '')       AS `kinder`,
    NULLIF(l.smallgroups, '')               AS `smallgroups`,
    NULLIF(NULLIF(f.famemail, '0'), '')     AS `famemail (Haushalt)`,
    l.crdate                                AS `crdate`,
    l.cruserid                              AS `cruserid`
FROM ko_leute AS l
LEFT JOIN ko_familie AS f ON f.famid = l.famid AND l.famid <> 0
WHERE l.deleted = 0
  AND (   COALESCE(l.ZusatzFeld02, '') NOT IN ('', '-')
       OR COALESCE(l.ZusatzFeld04, '') NOT IN ('', '-')
       OR COALESCE(l.ZusatzFeld11, '') NOT IN ('', '-')
       OR COALESCE(l.ZusatzFeld12, '') NOT IN ('', '-')
       OR COALESCE(l.ZusatzFeld15, '') NOT IN ('', '-')
       OR COALESCE(l.ZusatzFeld16, '') NOT IN ('', '-')
       OR COALESCE(l.ZusatzFeld17, '') NOT IN ('', '-')
       OR COALESCE(l.ZusatzFeld18, '') NOT IN ('', '-')
       OR COALESCE(l.ZusatzFeld19, '') NOT IN ('', '-')
       OR COALESCE(l.ZusatzFeld20, '') NOT IN ('', '-')
       OR COALESCE(l.kinder, '') NOT IN ('', '0')
       OR COALESCE(l.smallgroups, '') <> ''
       OR COALESCE(f.famemail, '') NOT IN ('', '0'))
ORDER BY l.nachname, l.vorname;
