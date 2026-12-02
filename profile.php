<?php
// 내 정보: 연령대·성별 바꾸기 (또래 비교에 사용)
//   결과 화면의 "또래 비교" 카드에서 바로 저장할 때도 이 파일로 보냅니다. (back=result 이면 결과 화면으로 돌아감)
require 'db.php';
require 'lib.php';
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
$uid = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(form_token(), (string) ($_POST['token'] ?? ''))) {
        $_SESSION['flash'] = '요청이 올바르지 않아요. 화면을 새로고침한 뒤 다시 눌러 주세요.';
    } else {
        [$age, $gender] = clean_profile($_POST['age_group'] ?? '', $_POST['gender'] ?? '');
        $stmt = $conn->prepare("UPDATE users SET age_group = ?, gender = ? WHERE user_id = ?");
        $stmt->bind_param('sss', $age, $gender, $uid);
        $stmt->execute();
        $_SESSION['flash'] = '내 정보를 저장했어요.' . ($age || $gender ? ' 이제 또래와 취향을 비교해 볼 수 있어요.' : '');
    }
    header('Location: ' . (($_POST['back'] ?? '') === 'result' ? 'result.php#sec-peers' : 'profile.php'));
    exit;
}

$stmt = $conn->prepare("SELECT user_id, name, age_group, gender FROM users WHERE user_id = ?");
$stmt->bind_param('s', $uid);
$stmt->execute();
$me = $stmt->get_result()->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>내 정보 - 음악 추천 대시보드</title>
<link rel="stylesheet" href="style.css">
</head>
<body class="has-nav">
<?php side_nav($conn, 'profile'); ?>
<div class="app">
  <div class="topbar">
    <span class="who">내 정보</span>
  </div>
  <?php flash(); ?>

  <form class="panel auth" method="post" style="margin:0;max-width:420px">
    <input type="hidden" name="token" value="<?= h(form_token()) ?>">
    <p><b><?= h($me['name']) ?></b> <span class="muted small">(아이디 <?= h($me['user_id']) ?>)</span></p>
    <?php profile_fields($me['age_group'], $me['gender']); ?>
    <p class="small muted">연령대·성별은 <b>또래와 취향을 비교</b>하는 데만 써요. 다른 사람에게 내 정보로 보이지 않고,
      통계는 5명 이상 모인 그룹만 보여 줘요. '선택 안 함'으로 바꾸면 비교에서 빠져요.</p>
    <div class="row"><button class="btn primary" type="submit">저장</button></div>
  </form>
</div>
</body>
</html>
