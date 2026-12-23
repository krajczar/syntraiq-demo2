<?php
// Nyelv: 한국어 — állapot: teljes — utolsó módosítás: 2026-12-21
return [
    'emails.title' => '알림',
    'emails.note' => '세션 언어로 표시되는 이메일 템플릿 미리보기입니다. 데모 환경: 실제 발송은 이루어지지 않으며, 발송은 시뮬레이션되어 기록됩니다.',
    'emails.template.label' => '템플릿',
    'emails.preview.title' => '미리보기',
    'emails.preview.recipient' => '수신자',
    'emails.preview.subject' => '제목',
    'emails.preview.body' => '본문',
    'emails.action.send_demo' => '발송 시뮬레이션 (데모)',
    'emails.sent' => '시뮬레이션 발송 기록됨: {template} → {recipient}',
    'emails.log.title' => '시뮬레이션 발송 기록',
    'emails.log.empty' => '아직 시뮬레이션 발송이 없습니다.',
    'emails.andon.name' => '안돈 에스컬레이션',
    'emails.andon.subject' => '[안돈] {machine}: {alert}',
    'emails.andon.body' => '{name}님 안녕하세요.

{machine} 설비에서 안돈 에스컬레이션이 발생했습니다: {alert}
발생 시각: {datetime}
설비와 진행 중인 생산 지시({order})를 확인해 주세요.

감사합니다.
Syntraiq MES',
    'emails.maintenance.name' => '보전 기한 알림',
    'emails.maintenance.subject' => '[보전] 기한 도래: {task} ({machine})',
    'emails.maintenance.body' => '{name}님 안녕하세요.

다음 보전 작업의 기한이 도래했습니다: {task}
설비: {machine}
기한: {due}
담당자: {assignee}

작업 일정을 계획해 주세요.

감사합니다.
Syntraiq MES',
    'emails.digest.name' => '일일 요약',
    'emails.digest.subject' => '[Syntraiq] 일일 요약 — {date}',
    'emails.digest.body' => '{name}님 안녕하세요.

일일 요약 ({date}):
- 평균 OEE: {oee}
- 가동 중인 설비: {running} / {total}
- 총 불량: {scrap}개
- 미결 CAPA 티켓: {capa}

자세한 내용은 Syntraiq 화면에서 확인하세요.

감사합니다.
Syntraiq MES',
    'emails.note_live' => '세션 언어로 이메일 템플릿을 미리 봅니다. 운영 모드: 실제 이메일 발송은 연결되어 있지 않으며, 발송은 여전히 시뮬레이션되어 기록됩니다.',
    'emails.action.send_live' => '발송 시뮬레이션',
    'emails.sent_live' => '시뮬레이션 발송이 기록되었습니다(실제 이메일은 발송되지 않음): {template} → {recipient}',
    'emails.log.title_live' => '시뮬레이션 발송 로그',
    'emails.log.empty_live' => '아직 시뮬레이션 발송이 없습니다.',
];
