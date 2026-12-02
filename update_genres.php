
<?php
require_once 'import_lib.php';

// 기타 장르인 가수들을 모두 자동 조회
function update_all_genres($conn) {

    set_time_limit(0);

    $unknown = UNKNOWN_GENRE;
    $batchSize = 10;

    $updated = 0;
    $failed = 0;
    $checked = 0;

    while (true) {

        // 아직 조회하지 않은 가수 10명 가져오기
        $stmt = $conn->prepare(
            "SELECT DISTINCT t.artist
             FROM tracks t
             LEFT JOIN genre_lookup_attempts g
               ON g.artist = t.artist
             WHERE t.genre = ?
               AND t.artist != ''
               AND g.artist IS NULL
             ORDER BY t.artist
             LIMIT ?"
        );

        $stmt->bind_param('si', $unknown, $batchSize);
        $stmt->execute();

        $result = $stmt->get_result();
        $artists = [];

        while ($row = $result->fetch_assoc()) {
            $artists[] = $row['artist'];
        }

        $stmt->close();

        // 남은 가수가 없으면 종료
        if (count($artists) === 0) {
            break;
        }

        $update = $conn->prepare(
            "UPDATE tracks
             SET genre = ?
             WHERE artist = ?
               AND genre = ?"
        );

        $record = $conn->prepare(
            "INSERT IGNORE INTO genre_lookup_attempts
             (artist, status, genre)
             VALUES (?, ?, ?)"
        );

        foreach ($artists as $artist) {

            $genre = trim(get_api_genre($artist));

            if ($genre === '' || $genre === $unknown) {
                $status = 'failed';
                $savedGenre = null;
                $failed++;
            } else {
                $update->bind_param(
                    'sss',
                    $genre,
                    $artist,
                    $unknown
                );

                $update->execute();

                $updated += $update->affected_rows;

                $status = 'success';
                $savedGenre = $genre;
            }

            $record->bind_param(
                'sss',
                $artist,
                $status,
                $savedGenre
            );

            $record->execute();

            $checked++;

            usleep(2100000);
        }

        $update->close();
        $record->close();
    }

    return [
        'checked' => $checked,
        'updated' => $updated,
        'failed' => $failed
    ];
}
