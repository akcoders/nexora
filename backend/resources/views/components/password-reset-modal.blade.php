{{-- HR / admin password change. Open with data-bs-target="#passwordModal" data-password-url data-password-name. --}}
<div class="modal fade" id="passwordModal" tabindex="-1" aria-labelledby="passwordModalTitle"><div class="modal-dialog modal-dialog-centered"><form method="POST" action="#" class="modal-content" data-password-form>@csrf
    <div class="modal-header"><div><h5 class="modal-title" id="passwordModalTitle">Change password</h5><small class="text-secondary notranslate" data-password-label></small></div><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body">
        <label class="form-check mb-2"><input class="form-check-input" type="radio" name="mode" value="default" checked data-password-mode><span class="form-check-label"><strong>Reset to the default password</strong><span class="d-block small text-secondary">The default is set in Settings → User accounts & passwords.</span></span></label>
        <label class="form-check mb-3"><input class="form-check-input" type="radio" name="mode" value="custom" data-password-mode><span class="form-check-label"><strong>Set a specific password</strong></span></label>
        <div class="d-none" data-password-custom>
            <label class="form-label">New password</label><input type="password" class="form-control mb-3" name="password" minlength="8" autocomplete="new-password" disabled>
            <label class="form-label">Confirm new password</label><input type="password" class="form-control" name="password_confirmation" minlength="8" autocomplete="new-password" disabled>
        </div>
        <div class="alert alert-light border small mt-3 mb-0">The user is signed out of the mobile app and must choose their own password at the next sign-in.</div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Change password</button></div>
</form></div></div>
@push('scripts')<script>
    (() => {
        const modal = document.getElementById('passwordModal');
        if (!modal) return;
        const form = modal.querySelector('[data-password-form]'), custom = modal.querySelector('[data-password-custom]');
        const sync = () => { const on = form.querySelector('[data-password-mode]:checked').value === 'custom'; custom.classList.toggle('d-none', !on); custom.querySelectorAll('input').forEach(input => { input.disabled = !on; input.required = on; }); };
        modal.addEventListener('show.bs.modal', event => { const trigger = event.relatedTarget; if (!trigger) return; form.action = trigger.dataset.passwordUrl; form.querySelector('[data-password-label]').textContent = trigger.dataset.passwordName; form.reset(); sync(); });
        form.addEventListener('change', sync);
    })();
</script>@endpush
