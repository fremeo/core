{function name="setting_section_title" title=''}
	{if $title == 'default'}{i18n key="setting_section_default"}
	{elseif $title == 'global'}{i18n key="setting_section_global"}
	{elseif $title == 'security'}{i18n key="setting_section_security"}
	{elseif $title == 'language'}{i18n key="setting_section_language"}
	{elseif $title == 'Performance'}{i18n key="setting_section_performance"}
	{else}{$title|escape}{/if}
{/function}

{function name="setting_section" node=[] level=5}
	{if !empty($node.Items)}
		<table class="table table-sm mb-3">
			<thead>
				<tr>
					<th scope="col">{i18n key="nav_settings"}</th>
					<th scope="col">{i18n key="user_value"}</th>
				</tr>
			</thead>
			<tbody>
				{foreach from=$node.Items item="item"}
					<tr>
						<td>
							<strong>{if $item.Module == 'fremeo/core'}
								{if $item.Key == 'security_enable_hash_input_names'}{i18n key="setting_hash_label"}
								{elseif $item.Key == 'enable_languages'}{i18n key="setting_languages_label"}
								{elseif $item.Key == 'backend_languages'}{i18n key="setting_backend_languages_label"}
								{elseif $item.Key == 'theme'}{i18n key="setting_theme_label"}
								{elseif $item.Key == 'theme_minify_css'}{i18n key="setting_minify_css_label"}
								{elseif $item.Key == 'theme_minify_js'}{i18n key="setting_minify_js_label"}
								{elseif $item.Key == 'theme_combine_css'}{i18n key="setting_combine_css_label"}
								{elseif $item.Key|substr:0:10 == 'theme_css_'}{i18n key="setting_css_label" values=['name' => $item.Key|substr:10]}
								{else}{$item.Meta.Label}{/if}
							{else}{$item.Meta.Label}{/if}</strong><br>
							<small class="text-body-secondary">{$item.Module}/<b>{$item.Key}</b></small>
							<br><small>{if $item.Module == 'fremeo/core'}
								{if $item.Key == 'security_enable_hash_input_names'}{i18n key="setting_hash_description"}
								{elseif $item.Key == 'enable_languages'}{i18n key="setting_languages_description"}
								{elseif $item.Key == 'backend_languages'}{i18n key="setting_backend_languages_description"}
								{elseif $item.Key == 'theme'}{i18n key="setting_theme_description"}
								{elseif $item.Key == 'theme_minify_css'}{i18n key="setting_minify_css_description"}
								{elseif $item.Key == 'theme_minify_js'}{i18n key="setting_minify_js_description"}
								{elseif $item.Key == 'theme_combine_css'}{i18n key="setting_combine_css_description"}
								{elseif $item.Key|substr:0:10 == 'theme_css_'}{i18n key="setting_css_description"}
								{else}{$item.Meta.Description}{/if}
							{else}{$item.Meta.Description}{/if}</small>
						</td>
						<td>{input p=['name' => "D[MODULE][D][{$item.Module}][SETTING][D][{$item.Key}][Value]", 'type' => $item.Meta.InputType, 'option' => $item.Meta.Options, 'value' => $item.Value, 'allow_empty' => $item.Meta.AllowEmpty|default:null]}</td>
					</tr>
				{/foreach}
			</tbody>
		</table>
	{/if}
	{if !empty($node.Children)}
		{foreach from=$node.Children key="childName" item="child"}
			<div class="border rounded p-3 mb-3">
				<h{$level} class="mb-3">{setting_section_title title=$childName}</h{$level}>
				{if $level < 6}{$nextLevel = $level + 1}{else}{$nextLevel = 6}{/if}
				{setting_section node=$child level=$nextLevel}
			</div>
		{/foreach}
	{/if}
{/function}

{block name="inner_body"}
	{foreach from=$D.R.SettingError|default:[] item=error}
		<div class="alert alert-danger" role="alert">{if $error.Code == 'backend_languages'}{i18n key="setting_error_backend_languages"}{elseif $error.Code == 'theme'}{i18n key="setting_error_theme" values=['module' => $error.Module]}{/if}</div>
	{/foreach}
	<form method="post" id="setting-list-form">
		<input type="hidden" name="R[ACTION]" value="save">

		<ul class="nav nav-tabs mb-3" role="tablist">
			{foreach from=$D.R.SETTING_VIEW key="tabName" item="tab" name="tabs"}
				<li class="nav-item" role="presentation">
					<button type="button" class="nav-link{if $smarty.foreach.tabs.first} active{/if}" data-bs-toggle="tab" data-bs-target="#settingtab-{$tabName|replace:' ':'_'}" role="tab">{setting_section_title title=$tabName}</button>
				</li>
			{/foreach}
		</ul>

		<div class="tab-content">
			{foreach from=$D.R.SETTING_VIEW key="tabName" item="tab" name="panes"}
				<div class="tab-pane fade{if $smarty.foreach.panes.first} show active{/if}" id="settingtab-{$tabName|replace:' ':'_'}" role="tabpanel">
					{setting_section node=$tab level=5}
				</div>
			{/foreach}
		</div>

	</form>
{/block}

{block name="inner_footer"}
	<div class="bg-body-tertiary border-top p-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
		<div class="d-flex gap-2">
			<button type="submit" form="setting-list-form" class="btn btn-primary btn-sm">{i18n key="user_save"}</button>
			<a class="btn btn-outline-secondary btn-sm" href="?R[Page]=admin__setting.list&amp;R[ModuleId]=fremeo/core">{i18n key="user_cancel"}</a>
		</div>
	</div>
{/block}