<?php

declare(strict_types=1);

namespace Modules\Contrib\Controllers;

use App\Controllers\BaseController;
use App\Models\User;
use App\Services\Moderation\ModLogService;
use App\Services\Moderation\ModPermissionService as Perm;
use Modules\Contrib\Models\Suggestion;
use Modules\Contrib\Services\SuggestionService as Svc;

/**
 * Düzenleme önerileri. Kullanıcı: /contribute/{doc|article}/{id} (giriş zorunlu, CSRF, oran sınırı).
 * Moderatör/yönetici: /moderation/suggestions (yetki: mod.edit_post + Mod CP erişimi).
 */
class SuggestionController extends BaseController
{
    private function member(): User
    {
        $u = $this->app->auth()->user();
        if (!$u) {
            $this->redirect(core_url('login'));
        }
        return $u;
    }

    private function reviewer(): ?User
    {
        $u = $this->member();
        return Perm::canAccessCp($u) && Perm::can($u, 'mod.edit_post') ? $u : null;
    }

    private function deny(): string
    {
        http_response_code(403);
        return $this->layout('403', ['pageTitle' => lang('error.forbidden'), 'message' => lang('error.no_permission')], false);
    }

    private function flash(string $type, string $msg): void
    {
        $this->app->session()->getFlashBag()->add($type, $msg);
    }

    private static function validType(string $t): bool
    {
        return $t === 'doc' || $t === 'article';
    }

    public function form(string $type, string $id): string
    {
        $u = $this->member();
        $cur = self::validType($type) ? Svc::current($type, (int) $id, $u) : null;
        if ($cur === null) {
            http_response_code(404);
            return $this->layout('404', ['pageTitle' => lang('error.not_found')], false);
        }
        return $this->layout('@Contrib/form', [
            'pageTitle' => core__('contrib.title'), 'type' => $type, 'id' => (int) $id, 'cur' => $cur, 'bodyB64' => base64_encode($cur['body']),
            'flashError' => $this->app->session()->getFlashBag()->get('contrib_error')[0] ?? null,
        ], false);
    }

    public function submit(string $type, string $id): void
    {
        $u = $this->member();
        $back = core_url('contribute/' . $type . '/' . (int) $id);
        if (!self::validType($type) || !core_csrf_valid('contrib', (string) ($_POST['_token'] ?? ''))) {
            $this->flash('contrib_error', core__('common.invalid_csrf'));
            $this->redirect($back);
        }
        $err = Svc::submit($u, $type, (int) $id, (string) ($_POST['title'] ?? ''), (string) ($_POST['body'] ?? ''), (string) ($_POST['note'] ?? ''));
        if ($err !== null) {
            $this->flash('contrib_error', core__($err));
            $this->redirect($back);
        }
        $this->flash('contrib_ok', core__('contrib.sent'));
        $this->redirect(core_url('contribute/mine'));
    }

    public function mine(): string
    {
        $u = $this->member();
        return $this->layout('@Contrib/mine', [
            'pageTitle' => core__('contrib.mine'),
            'items' => Suggestion::where('user_id', $u->id)->orderByDesc('id')->limit(50)->get(),
            'flashOk' => $this->app->session()->getFlashBag()->get('contrib_ok')[0] ?? null,
        ], false);
    }

    public function queue(): string
    {
        if (!$this->reviewer()) {
            return $this->deny();
        }
        $status = in_array($_GET['status'] ?? '', ['accepted', 'rejected'], true) ? $_GET['status'] : 'pending';
        return $this->layout('@Contrib/queue', [
            'pageTitle' => core__('contrib.queue'), 'modNavActive' => 'suggestions', 'status' => $status,
            'items' => Suggestion::with('author:id,username')->where('status', $status)->orderByDesc('id')->limit(100)->get(),
        ], false);
    }

    public function show(string $id): string
    {
        $rev = $this->reviewer();
        if (!$rev) {
            return $this->deny();
        }
        $s = Suggestion::with('author:id,username')->find((int) $id);
        $cur = $s ? Svc::current($s->target_type, (int) $s->target_id, $rev) : null;
        if (!$s) {
            http_response_code(404);
            return $this->layout('404', ['pageTitle' => lang('error.not_found')], false);
        }
        return $this->layout('@Contrib/review', [
            'pageTitle' => core__('contrib.review'), 'modNavActive' => 'suggestions', 's' => $s, 'cur' => $cur,
            'titleDiff' => $cur ? Svc::diff($cur['title'], $s->title) : [],
            'diff' => $cur ? Svc::diff(Svc::pretty($cur['body']), Svc::pretty($s->body)) : [],
            'conflict' => $cur && Svc::hash($cur['title'], $cur['body']) !== $s->base_hash,
        ], false);
    }

    public function decide(string $id): void
    {
        $rev = $this->reviewer();
        $back = core_url('moderation/suggestions');
        if (!$rev) {
            $this->redirect($back);
        }
        $s = Suggestion::find((int) $id);
        if (!$s || $s->status !== 'pending' || !core_csrf_valid('contrib_mod', (string) ($_POST['_token'] ?? ''))) {
            $this->flash('mod_error', core__('common.invalid_csrf'));
            $this->redirect($back);
        }
        if (($_POST['decision'] ?? '') === 'accept') {
            $err = Svc::accept($s, $rev, ($_POST['force'] ?? '') === '1');
            if ($err !== null) {
                $this->flash('mod_error', core__($err));
                $this->redirect(core_url('moderation/suggestions/' . $s->id));
            }
            ModLogService::record($rev, 'suggestion_accept', $s->target_type, (int) $s->target_id, null, null, (int) $s->user_id, null, ['suggestion_id' => (int) $s->id]);
            $this->flash('mod_ok', core__('contrib.accepted'));
        } else {
            Svc::reject($s, $rev, (string) ($_POST['review_note'] ?? ''));
            ModLogService::record($rev, 'suggestion_reject', $s->target_type, (int) $s->target_id, null, null, (int) $s->user_id, null, ['suggestion_id' => (int) $s->id]);
            $this->flash('mod_ok', core__('contrib.rejected'));
        }
        $this->redirect($back);
    }
}
