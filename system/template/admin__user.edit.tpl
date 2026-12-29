{block name="inner_body"}
	<form method="post" id="user-edit-form">
		<input type="hidden" name="R[ACTION]" value="{if $D.R.ACTION|default:'' == 'new'}new{else}save{/if}">
		<table class="table rounded-top">
			<thead class="table-light">
				<tr><th scope="col">{i18n key="user_field"}</th><th scope="col">{i18n key="user_value"}</th></tr>
			</thead>
			<tbody>
				{foreach from=$D.USER.D|default:[] key="kUSR" item="USR"}
					<tr><th scope="row">{i18n key="user_active"}</th><td>{input p=['name' => "D[USER][D][{$kUSR}][Active]", 'type' => 'checkbox', 'value' => $USR.Active|default:0]}</td></tr>
					<tr><th scope="row">{i18n key="user_name"}</th><td>{input p=['name' => "D[USER][D][{$kUSR}][Name]", 'type' => 'text', 'value' => $USR.Name|default:''|escape]}</td></tr>
					<tr><th scope="row">{i18n key="user_mail"}</th><td>{input p=['name' => "D[USER][D][{$kUSR}][Mail]", 'type' => 'text', 'value' => $USR.Mail|default:''|escape]}</td></tr>
					<tr><th scope="row">{i18n key="user_language"}</th><td>{input p=['name' => "D[USER][D][{$kUSR}][LanguageId]", 'type' => 'select', 'option' => $D.R.BackendLanguageOptions, 'value' => $USR.LanguageId|default:'']}</td></tr>
					<tr><th scope="row">{i18n key="user_password"}</th><td>{input p=['name' => "D[USER][D][{$kUSR}][Password]", 'type' => 'password']}</td></tr>
					<tr>
						<th scope="row">{i18n key="user_groups"}</th>
						<td>{foreach from=$D.USER_GROUP.D|default:[] key="kUG" item="UG"}
							<span class="badge text-bg-secondary">{input p=['name' => "D[USER][D][{$kUSR}][GROUP][D][{$kUG}][Active]", 'type' => 'checkbox', 'value' => $USR.GROUP.D[$kUG].Active|default:0]} {$UG.Name|default:$kUG|escape}</span>
						{/foreach}</td>
					</tr>
				{/foreach}
			</tbody>
		</table>
	</form>
{/block}

{block name="inner_footer"}
	<div class="bg-body-tertiary border-top p-2 d-flex gap-2">
		<button type="submit" form="user-edit-form" class="btn btn-primary btn-sm">{i18n key="user_save"}</button>
		<a class="btn btn-outline-secondary btn-sm" href="?R[Page]=admin__user.list&amp;R[ModuleId]=fremeo/core">{i18n key="user_cancel"}</a>
	</div>
{/block}
