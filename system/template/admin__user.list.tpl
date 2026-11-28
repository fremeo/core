{block name="inner_body"}
	<form method="post" id="user-list-form">
		<input type="hidden" name="R[ACTION]" value="save">
		<div class="p-2">
			<a href="?R[Page]=admin__user.edit&amp;R[ModuleId]=fremeo/core&amp;R[ACTION]=new" class="btn btn-primary btn-sm">{i18n key="user_new"}</a>
		</div>
		<div class="table-responsive">
			<table class="table table-hover align-middle">
				<thead>
					<tr>
						<th scope="col">{i18n key="user_id"}</th>
						<th scope="col">{i18n key="user_active"}</th>
						<th scope="col">{i18n key="user_name"}</th>
						<th scope="col">{i18n key="user_mail"}</th>
						<th scope="col">{i18n key="user_groups"}</th>
						<th scope="col"></th>
					</tr>
				</thead>
				<tbody>
					{foreach from=$D.USER.D|default:[] key="kUSR" item="USR"}
						<tr>
							<th scope="row"><a href="?R[Page]=admin__user.edit&amp;R[ModuleId]=fremeo/core&amp;R[Id]={$kUSR|escape:'url'}">{$kUSR|escape}</a></th>
							<td>{input p=['name' => "D[USER][D][{$kUSR}][Active]", 'type' => 'checkbox', 'value' => $USR.Active|default:0]}</td>
							<td>{$USR.Name|default:''|escape}</td>
							<td>{$USR.Mail|default:''|escape}</td>
							<td>{foreach from=$USR.GROUP.D|default:[] key="kUG" item="UG"}<span class="badge text-bg-secondary">{$D.USER_GROUP.D[$kUG].Name|default:$kUG|escape}</span> {/foreach}</td>
							<td class="text-end">
								{if !($USR.Undeletable|default:0) && $kUSR != ($D.SESSION.UserId|default:'')}
									<input type="hidden" name="R[DeleteUser][]" value="{$kUSR|escape}" disabled>
									<button type="button" class="btn btn-outline-danger btn-sm user-delete" data-confirm="{i18n key='user_delete_confirm'}" aria-label="{i18n key='user_delete'}"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
								{/if}
							</td>
						</tr>
					{/foreach}
				</tbody>
			</table>
		</div>
	</form>
	<script>
		document.querySelectorAll('.user-delete').forEach(function (button) {
			button.addEventListener('click', function () {
				if (!confirm(button.dataset.confirm)) return;
				const row = button.closest('tr');
				row.querySelector('input[name="R[DeleteUser][]"]').disabled = false;
				row.classList.add('d-none');
			});
		});
	</script>
{/block}

{block name="inner_footer"}
	<div class="bg-body-tertiary border-top p-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
		<div class="d-flex gap-2">
			<button type="submit" form="user-list-form" class="btn btn-primary btn-sm">{i18n key="user_save"}</button>
			<a class="btn btn-outline-secondary btn-sm" href="?R[Page]=admin__user.list&amp;R[ModuleId]=fremeo/core">{i18n key="user_cancel"}</a>
		</div>
		<div class="text-body-secondary">{i18n key="user_count" values=['count' => $D.USER.COUNT|default:0]}</div>
	</div>
{/block}
