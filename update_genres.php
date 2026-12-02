
<?php
require_once 'import_lib.php';

// 1. 일반 업로드용: 아직 조회하지 않은 기타 가수만 조회
function update_unknown_genres($conn) {
    return update_genres($conn, false);
}

// 2. 전체 재분류용: 모든 가수를 다시 조회
function reclassify_all_genres($conn) {
    return update_genres($conn, true);
}

// 실제 장르 조회 처리
function update_genres($conn, $reclassify = false) {
    set_time_limit(0);

    $unknown = UNKNOWN_GENRE;
    $batchSize = 10;

    $updated = 0;
    $failed = 0;
    $checked = 0;

    // 재분류라면 전체 가수, 일반 조회라면 아직 조회하지 않은 기타 가수
    if ($reclassify) {
        $sql = "SELECT DISTINCT artist
                FROM tracks
                WHERE artist != ''
                ORDER BY artist";
    } else {
        $sql = "SELECT DISTINCT t.artist
                FROM tracks t
                LEFT JOIN genre_lookup_attempts g
                  ON g.artist = t.artist
                WHERE t.genre = ?
                  AND t.artist != ''
                  AND g.artist IS NULL
                ORDER BY t.artist";
    }

    if ($reclassify) {
    $result = $conn->query($sql);
    } else {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('s', $unknown);
        $stmt->execute();
        $result = $stmt->get_result();
    }

    $artists = [];

    while ($row = $result->fetch_assoc()) {
        $artists[] = $row['artist'];
    }

    if (!$reclassify) {
    $stmt->close();
    }

    // 조회 결과를 10명씩 처리
    foreach (array_chunk($artists, $batchSize) as $batch) {
        foreach ($batch as $artist) {
            $genre = trim(get_api_genre($artist));

            if ($genre === '' || $genre === $unknown) {
                $status = 'failed';
                $savedGenre = null;
                $failed++;
            } else {
                if ($reclassify) {
                    $update = $conn->prepare(
                        "UPDATE tracks SET genre = ? WHERE artist = ?"
                    );
                } else {
                    $update = $conn->prepare(
                        "UPDATE tracks SET genre = ?
                         WHERE artist = ? AND genre = ?"
                    );
                }

                if ($reclassify) {
                    $update->bind_param('ss', $genre, $artist);
                } else {
                    $update->bind_param('sss', $genre, $artist, $unknown);
                }

                $update->execute();
                $updated += $update->affected_rows;
                $update->close();

                $status = 'success';
                $savedGenre = $genre;
            }

            // 기존 조회 기록도 최신 결과로 갱신
            $record = $conn->prepare(
                "INSERT INTO genre_lookup_attempts
                 (artist, status, genre)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                 status = VALUES(status),
                 genre = VALUES(genre),
                 attempted_at = CURRENT_TIMESTAMP"
            );

            $record->bind_param('sss', $artist, $status, $savedGenre);
            $record->execute();
            $record->close();

            $checked++;
            usleep(2100000);
        }
    }

    return [
        'checked' => $checked,
        'updated' => $updated,
        'failed' => $failed
    ];
}
