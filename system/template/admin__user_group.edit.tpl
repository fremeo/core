{block name="inner_body"}
	<form method="post" id="group-edit-form">
		<input type="hidden" name="R[ACTION]" value="{if $D.R.ACTION|default:'' == 'new'}new{else}save{/if}">
		{if $D.R.GroupIdError == 'duplicate'}<div class="alert alert-danger">{i18n key="group_id_duplicate"}</div>{/if}
		{if $D.R.GroupIdError == 'invalid'}<div class="alert alert-danger">{i18n key="group_id_invalid"}</div>{/if}
		{foreach from=$D.USER_GROUP.D|default:[] key="kUG" item="UG"}
			<table class="table">
				<thead><tr><th scope="col">{i18n key="user_field"}</th><th scope="col">{i18n key="user_value"}</th></tr></thead>
				<tbody>
					<tr><th scope="row">{i18n key="group_id"}</th><td>
						{if $D.R.ACTION|default:'' == 'new'}
							<input type="text" class="form-control" name="R[GroupId]" value="{$D.R.GroupId|default:''|escape}">
						{else}{$kUG|escape}{/if}
					</td></tr>
					<tr><th scope="row">{i18n key="user_active"}</th><td>{input p=['name' => "D[USER_GROUP][D][{$kUG}][Active]", 'type' => 'checkbox', 'value' => $UG.Active|default:0]}</td></tr>
					<tr><th scope="row">{i18n key="user_name"}</th><td>{input p=['name' => "D[USER_GROUP][D][{$kUG}][Name]", 'type' => 'text', 'value' => $UG.Name|default:''|escape]}</td></tr>
					<tr><th scope="row">{i18n key="group_rights"}</th><td>
						{foreach from=$D.R.GroupRights item="page"}
							<label class="form-check">
								{input p=['name' => "D[USER_GROUP][D][{$kUG}][PAGE][D][{$page}][Active]", 'type' => 'checkbox', 'value' => $UG.PAGE.D[$page].Active|default:0]}
								<span>{$page|escape}</span>
							</label>
						{/foreach}
					</td></tr>
				</tbody>
			</table>
		{/foreach}
	</form>
	{if $D.R.GroupIdError}
		<script>
			document.querySelectorAll('#group-edit-form input[ischanged]').forEach(function (field) {
				if (field.type === 'hidden') {
					const checkbox = field.nextElementSibling;
					if (checkbox && checkbox.type === 'checkbox') {
						const checked = checkbox.checked;
						const value = field.value;
						field.defaultValue = '0';
						checkbox.defaultChecked = false;
						field.value = value;
						checkbox.checked = checked;
						checkbox.dispatchEvent(new Event('change', { bubbles: true }));
					}
				} else {
					const value = field.value;
					field.defaultValue = '';
					field.value = value;
					input_onmouseout(field);
				}
			});
		</script>
	{/if}
{/block}

{block name="inner_footer"}
	<div class="bg-body-tertiary border-top p-2 d-flex gap-2">
		<button type="submit" form="group-edit-form" class="btn btn-primary btn-sm">{i18n key="user_save"}</button>
		<a class="btn btn-outline-secondary btn-sm" href="?R[Page]=admin__user_group.list&amp;R[ModuleId]=fremeo/core">{i18n key="user_cancel"}</a>
	</div>
{/block}
