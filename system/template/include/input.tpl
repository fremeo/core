{function name=input p=null}
{strip}
	{*$p.ischanged = ($p.ischanged == 1)?$p.ischanged:0*}
	
		{if $p.type == 'file_old'}
			<div class="input-group mb-0 {if $p.required}{if !$p.name}has-error{else}has-success{/if}{/if}">
				 <div class="input-group-prepend">
					<span class="input-group-text" title="<img src='file/{$D.SESSION.ACCOUNT_ID}/{$D.PLATFORM_ID}/{$p.value}_100x100.jpg'>" style="background: url(file/{$D.SESSION.ACCOUNT_ID}/{$D.PLATFORM_ID}/{$p.value}_30x30.jpg) center center no-repeat;height:30px;width:30px;"></span>
				</div>
				<input class="form-control" name="{$D.C.Security->registerSecurityD($p.name)}" value="{$p.value}">
				{if $p.help}
				<div class="input-group-append">
					<span class="input-group-text p-1" style="cursor:pointer;" title="{$p.help}">&#xf128;</span>
				</div>
				{/if}
			</div>
		{elseif $p.type == 'file' && $p.upload|default:''}
			{* Formulargebundene Datei-Properties: Uploadname fuer $_FILES, Wert als registrierter Patternpfad. *}
			<input type="hidden" data-file-value id="{md5($p.name)}" name="{$D.C.Security->registerSecurityD($p.name)|escape}" value="{$p.value}">
			<input type="file" class="form-control" name="{$p.upload|escape}[]" multiple>
			{if $p.value}<small class="d-block text-body-secondary text-break">{$p.value}</small>{/if}
		{elseif $p.type == 'file'}
			
			<input type="hidden" id="input_{md5($p.name)}" class="form-control" name="{$D.C.Security->registerSecurityD($p.name)}" value="{$p.value}">
			<div id="fileuploadDropZone_{md5($p.name)}" class="p-1" style="/*max-width:500px;overflow-y:auto;*/overflow:hidden;height:60px;position:relative;background:#ddd; border:none !important;"
			ondrop="$(this).css('background','#ddd')" 
			ondragleave="$(this).css('background','#ddd')" 
			ondragover="$(this).css('background','#999')">
				<ul id="file_{md5($p.name)}" class="list-group list-group-horizontal">
					{$file = explode('|',$p.value)}
					{foreach from=$file key=$kFile item=File}
					<li id="LiFile_{$File}" title="<img src='file/{$D.SESSION.ACCOUNT_ID}/{$D.PLATFORM_ID}/{$File}_200x200.jpg'>" class="list-group-item" style="margin:1px; float: left;cursor:pointer;height:50px;width:50px;background:#fff url('file/{$D.SESSION.ACCOUNT_ID}/{$D.PLATFORM_ID}/{$File}_50x50.jpg') center center no-repeat;">
						<input type='hidden' group='file_md5' value='{$File}'>
						<button onclick="FileDeleate('{$File}')" class='btn btn-danger p-0' style='position:absolute;top:0px;right:0px;' type='button'></button>
					</li>
					{/foreach}
				</ul>
				<div id="fileuploadButton_{md5($p.name)}" style="right:0px;top:10px;position:absolute;"></div>
				
			</div>
			
			<script>
				$(document).ready(function()
				{
					$("#fileuploadButton_{md5($p.name)}").uploadFile({
					url:'setfile/{$D.ACCOUNT_ID}/{$D.PLATFORM_ID}',
					fileName:"files",
					multiple:true,
					dragDrop:false,
					dropZone: $('#fileuploadDropZone_{md5($p.name)}'),
					returnType:"json",
					onSuccess:function(files,data,xhr,pd)
					{
						if($('#input_{md5($p.name)}').val()) {
							$('#input_{md5($p.name)}').val( $('#input_{md5($p.name)}').val()+"|"+data.file_id);
						} else { $('#input_{md5($p.name)}').val( data.file_id); }

						html = "<li id='LiFile_"+data.file_id+"' class='list-group-item' style=\"margin:1px; float: left;cursor:pointer;height:50px;width:50px;background:#fff url('file/{$D.SESSION.ACCOUNT_ID}/{$D.PLATFORM_ID}/"+data.file_id+"_50x50.jpg') center center no-repeat;\">"
						+ "<input type='hidden' group='file_md5' value='"+data.file_id+"'>"
						+ "<button onclick=\"FileDeleate('{$File}')\" class='btn btn-danger p-0' style='position:absolute;top:0px;right:0px;' type='button'></button>"
						+ "</li>";
						$('#file_{md5($p.name)}').append(html);
						
					}
					}); 
				});
				FileDeleate = function(file_md5) {
					$('#LiFile_'+file_md5).remove();
					FileSort();
				}
				//Sortierung
				FileSort = function() {
						$('#input_{md5($p.name)}').val('');
						$('ul#file_{md5($p.name)} > li').each(function(index, element){
							$('#input_{md5($p.name)}').val( $('#input_{md5($p.name)}').val() + ((index>0)?'|':'')+ $(this).find("input[group='file_md5']").val() );
						});
					}

				$(function() {
					$( "#file_{md5($p.name)}" ).sortable({
						connectWith: "#file_{md5($p.name)}",
						stop: function(event, ui) {
							/*
								$('#input_{md5($p.name)}').val('');
								$('ul#file_{md5($p.name)} > li').each(function(index, element){
									//$(this).find("input[group='file_md5']").val(index);
									
									$('#input_{md5($p.name)}').val( $('#input_{md5($p.name)}').val() + ((index>0)?'|':'')+ $(this).find("input[group='file_md5']").val() );
								});
								*/
								FileSort();
						}
					});
					$( "#file_{md5($p.name)}" ).disableSelection();
					});

					
			</script>
		{elseif $p.type == 'fileinput'}
			{*
				Natives Datei-Feld (Bootstrap 5 form-control). Parameter: name, multiple, accept (z.B. 'image/*'), help, required, readonly, queue, upload_token.
				Der name muss ein Top-Level-Name sein (kein D[...]), damit $_FILES['name'] direkt an $C['modul']['File']->add() übergeben werden kann.
				Das Formular braucht enctype="multipart/form-data".
			*}
			{if $p.queue}<div class="file-upload-queue" data-upload-queue="1" data-upload-token="{$p.upload_token|escape}">{/if}
			<input type="file" class="form-control" id="file_{md5($p.name)}" name="{$D.C.Security->registerSecurityD($p.name)}{if $p.multiple}[]{/if}" {if $p.multiple}multiple {/if}{if $p.accept}accept="{$p.accept|escape}" {/if}{if $p.required}required {/if}{if $p.readonly}disabled {/if}>
			{if $p.queue}<span class="img-progress small" role="status" hidden></span><progress class="img-progressbar w-100" max="100" value="0" aria-label="Upload-Fortschritt" hidden></progress></div>{/if}
			{if $p.help}<div class="form-text">{$p.help}</div>{/if}
		{elseif $p.type == 'image'}
			{*
				Bilder-Feld: kompakte Kacheln mit Löschen, Drag&Drop-Sortierung, Titelbild und "+" zum Hinzufügen. Alles per Parameter schaltbar.
				name       Pfad der Bild-Datensätze, z.B. "D[ALBUM][D][{$id}][IMAGE][D]". Je Bild werden Felder darunter gepostet:
				             {name}[{key}][{sortfield}] = Position (nur bei sortable), {name}[{key}][__DELETE__] = 1 (nur bei gelöschten, deletable)
				             Ohne name werden keine Felder pro Bild gepostet (Einzelbild-Feld, siehe mainname).
				value      Array key => [FileId, Sort ...] in Anzeigereihenfolge (FileId fehlt: key wird als Datei-ID genommen)
				filefield  Feldname der Datei-ID (Standard FileId)          sortfield  Feldname der Position (Standard Sort)
				sortable   1 = per Drag&Drop sortierbar                      deletable  1 = Papierkorb unten rechts am Bild
				max        maximale Anzahl Bilder (ohne max: unbegrenzt)    upload     Feldname für neue Dateien, z.B. "images" (=> $_FILES['images']); aktiviert die "+"-Kachel
				accept     Dateityp der Auswahl (Standard image/*)          size       Kachelgröße in px (Standard 64)
				preview    1 = lokale Miniaturen; deletable/sortable gelten auch fuer neue Dateien
				mainname   Feldname für die gewählte Datei-ID (hidden). Bei max=1 ist das Einzelbild-Feld für ein Feld wie "FileId": Papierkorb leert den Wert,
				             ein neu hochgeladenes Bild (upload) setzt der Server. Bei max>1 aktiviert mainname zusätzlich den Stern (Titelbild) je Kachel.
				main       aktuelle Datei-ID
				help       Hilfetext
				queue      1 = Dateien beim Speichern einzeln senden; Seite muss UploadQueue-JSON-Antworten und UploadToken bereitstellen.
				Dateien koennen per Klick oder Drop zugewiesen werden; beide Wege laden erst beim Speichern hoch.
				Bilder werden als file/{id}_{res}x{res}.webp geladen (res = 2 x size). Das Formular braucht enctype="multipart/form-data".
				Gelöschte Bilder trägt nur der Server aus: __DELETE__ ist nur ein Flag, Dateien selbst löscht z.B. $C['modul']['File']->delete().
			*}
			{$h = md5($p.name|cat:$p.mainname|cat:$p.upload)}
			{$size = $p.size}{if !$size}{$size = 64}{/if}
			{$res = $p.res}{if !$res}{$res = $size * 2}{/if}
			{$ff = $p.filefield}{if !$ff}{$ff = 'FileId'}{/if}
			{$sf = $p.sortfield}{if !$sf}{$sf = 'Sort'}{/if}
			{$count = 0}{if $p.value}{$count = count($p.value)}{/if}
			<div id="img_{$h}" class="img-input d-flex flex-wrap gap-1" data-max="{if $p.max}{$p.max}{else}0{/if}"{if $p.queue} data-upload-queue="1" data-upload-token="{$p.upload_token|escape}"{/if}>
				{foreach $p.value as $id => $item}
					{$fid = $item[$ff]}{if !$fid}{$fid = $id}{/if}
					<div class="img-tile position-relative border rounded overflow-hidden bg-light" data-fid="{$fid|escape}" style="width:{$size}px;height:{$size}px;{if $p.sortable}cursor:move;{/if}"{if $p.sortable} draggable="true"{/if}{if $item.Title} title="{$item.Title|escape}"{/if}>
						<picture>
							<source srcset="file/{$fid|escape}_{$res}x{$res}.avif" type="image/avif">
							<source srcset="file/{$fid|escape}_{$res}x{$res}.webp" type="image/webp">
							<img src="file/{$fid|escape}_{$res}x{$res}.jpg" width="{$size}" height="{$size}" class="w-100 h-100 object-fit-cover" alt="" loading="lazy" draggable="false">
						</picture>
						
						
						{if $p.sortable && $p.name}<input type="hidden" class="img-sort" name="{$D.C.Security->registerSecurityD($p.name|escape)}[{$id|escape}][{$sf}]" value="{if isset($item[$sf])}{$item[$sf]}{else}{$id@index}{/if}">{/if}
						{if $p.deletable}
							{if $p.name}<input type="hidden" class="img-delflag" name="{$D.C.Security->registerSecurityD($p.name|escape)}[{$id|escape}][__DELETE__]" value="1" disabled>{/if}
							<button type="button" class="img-del btn btn-danger position-absolute bottom-0 end-0 p-0 lh-1 rounded-0 rounded-top-start" style="width:22px;height:22px;" title="Entfernen"><i class="fa-solid fa-trash-can" style="font-size:11px;"></i></button>
						{/if}
						{if $p.mainname && $p.max != 1}
							<button type="button" class="img-main btn btn-dark bg-opacity-50 border-0 position-absolute top-0 start-0 p-0 lh-1 rounded-0 rounded-bottom-end" style="width:22px;height:22px;" title="Als Titelbild"><i class="fa-star {if $p.main == $fid}fa-solid text-warning{else}fa-regular text-white{/if}" style="font-size:11px;"></i></button>
						{/if}
					</div>
				{/foreach}
				{if $p.upload}
					{if $p.preview}
						<template data-image-previews data-size="{$size|escape}">
							<div class="img-pending position-relative border border-primary rounded overflow-hidden" style="width:{$size}px;height:{$size}px;{if $p.sortable}cursor:move;{/if}"{if $p.sortable} draggable="true"{/if}>
								<img class="w-100 h-100 object-fit-cover" width="{$size}" height="{$size}" draggable="false" alt="">
								{if $p.deletable}
									<button type="button" class="img-pending-del btn btn-danger position-absolute bottom-0 end-0 p-0 lh-1 rounded-0 rounded-top-start" style="width:22px;height:22px;" title="{i18n key='input_image_remove_pending'}" aria-label="{i18n key='input_image_remove_pending'}"><i class="fa-solid fa-trash-can" style="font-size:11px;"></i></button>
								{/if}
							</div>
						</template>
					{/if}
					<label for="img_file_{$h}" class="img-add btn btn-outline-secondary position-relative d-flex align-items-center justify-content-center p-0{if $p.max && $count >= $p.max} d-none{/if}" style="width:{$size}px;height:{$size}px;border-style:dashed;" title="Bilder hinzufügen">
						<i class="fa-solid fa-plus"></i>
							<span class="img-progress small" role="status" hidden></span>
							<progress class="img-progressbar position-absolute bottom-0 start-0 w-100" style="height:5px;" max="100" value="0" aria-label="Upload-Fortschritt" hidden></progress>
						<input type="file" id="img_file_{$h}" class="img-file d-none" name="{$p.upload|escape}[]" multiple accept="{if $p.accept}{$p.accept|escape}{else}image/*{/if}">
						<span class="img-addcount badge text-bg-primary position-absolute top-0 end-0 d-none"></span>
					</label>
				{/if}
				{if $p.mainname}<input type="hidden" class="img-mainval" name="{$D.C.Security->registerSecurityD($p.mainname|escape)}" value="{$p.main|escape}">{/if}
			</div>
			<div class="form-text"><span class="img-n">{$count}</span>{if $p.max} / {$p.max}{/if} Bilder{if $p.help} &ndash; {$p.help}{/if}</div>
		{elseif $p.type == 'radio'}
		<section class="section-preview">
			{foreach name=nVAL from=$p.option key="kVAL" item="VAL"}
			<div class="custom-control custom-radio">
				<input type="radio" ischanged="0" onmouseout="input_onmouseout(this);" onfocusout="input_onmouseout(this);" class="custom-control-input" value="{$kVAL}" onclick="{$p.onclick}" {if $kVAL == $p.value}checked{/if} {if $p.group}group="{$p.group}"{/if} id="radio{md5($p.name)}_{$smarty.foreach.nVAL.index}" name="{$D.C.Security->registerSecurityD($p.name)}">
				<label class="custom-control-label" for="radio{md5($p.name)}_{$smarty.foreach.nVAL.index}">{$VAL}</label>
			</div>
			{/foreach}
		</section>
		{elseif $p.type == 'multiselect'}
			<div class="input-group mb-0 {if $p.required}{if !$p.name}has-error{else}has-success{/if}{/if}">
				<input id="{md5($p.name)}VALUE" value="{$p.value}" name="{$D.C.Security->registerSecurityD($p.name)}" type="hidden">
				<select multiple 
				{if $p.title}title="{$p.title}"{/if}
				{if $p.readonly}readonly{/if} class="form-control" ischanged="0" 
				{if !$p.readonly}
				onmouseout="input_onmouseout(this);" 
				onfocusout="input_onmouseout(this);" style="width:100%;" 
				onchange="$('#{md5($p.name)}VALUE').val( $(this).val() );$('#{md5($p.name)}VALUE').val($('#{md5($p.name)}VALUE').val().replace(/,/g, '|'));/*document.getElementById('id{md5($p.name)}ACTIVE').value = ($('#{md5($p.name)}VALUE').val().length >0)?1:-2;*/"
				{else}
				readonly="readonly"
				{/if}>
					<option value="">---</option>
					{$FIND = 0}
					
					{foreach name=nVAL from=$p.option key="kVAL" item="VAL"}
						
						
						{*$value = ($p.optionkey)?str_replace("|",'',$p.optionkey[$smarty.foreach.nVAL.index]):$value}
						{$valueValue = ($p.optionvalue)?str_replace("\r",'',$p.optionvalue[$smarty.foreach.nVAL.index]):$value*}
						{$p.value = trim($p.value)}
						{if strpos($p.option[$smarty.foreach.nVAL.index],'|') !== false}
							{$val = explode('|',$p.option[$smarty.foreach.nVAL.index])}
							{$value = $val[1]|replace:"\r":""}
							{$valueKey = trim($val[0])|replace:"\r":""}
						{else}
							{$value = $p.option[$smarty.foreach.nVAL.index]|replace:"\r":""}
							{$valueKey = trim($p.option[$smarty.foreach.nVAL.index])|replace:"\r":""}
						{/if}

						{if $p.option[$smarty.foreach.nVAL.index]|strstr:"["}
							<optgroup label="{$value}">
						{else}
							<option {if strpos($p.value, $valueKey) !== false}selected{/if} value="{$valueKey}">{$value}</option>
							{if strpos($p.value, $valueKey) !== false}{$FIND = 1}{/if}
						{/if}
						{if $p.option[$smarty.foreach.nVAL.index]|strstr:"["}
							</optgroup>
						{/if}
					{/foreach}
					{if !$FIND && $p.value != ''}
						<option style="color:red;background:#fcc;" value="{trim($p.value)}" selected>{$p.value}</option>
					{/if}
				</select>
				{if $p.help}
				<div class="input-group-append">
					<span class="input-group-text p-1" style="cursor:pointer;" title="{$p.help}">&#xf128;</span>
				</div>
				{/if}
			</div>
		{elseif $p.type == 'select'}
			{* allow_empty=false unterdrueckt die automatische Leeroption; explizite Optionen bleiben erhalten. *}
			<div class="input-group mb-0 {if $p.required}{if !$p.name}has-error{else}has-success{/if}{/if}">
				<select {if $p.form|default:''}form="{$p.form|escape}"{/if} {if $p.readonly}readonly{/if} class="form-control {if $p.required} border-danger{/if}" ischanged="0"
				{if $p.onchange}onchange="{$p.onchange}"{/if}
				{*onmouseout="input_onmouseout(this);" 
				onfocusout="input_onmouseout(this);"*}
				onchange="input_onmouseout(this);" 
				style="width:100%;" name="{$D.C.Security->registerSecurityD($p.name)}">
					{if !isset($p.allow_empty) || $p.allow_empty}<option value="">---</option>{/if}
					{$FIND = 0}
					
					{foreach name=nVAL from=$p.option key="kVAL" item="VAL"}
						
						
						{*$value = ($p.optionkey)?str_replace("|",'',$p.optionkey[$smarty.foreach.nVAL.index]):$value}
						{$valueValue = ($p.optionvalue)?str_replace("\r",'',$p.optionvalue[$smarty.foreach.nVAL.index]):$value*}
						{$p.value = trim($p.value)}
						{if strpos($p.option[$smarty.foreach.nVAL.index],'|') !== false}
							{$val = explode('|',$p.option[$smarty.foreach.nVAL.index])}
							{$value = $val[1]|replace:"\r":""}
							{$valueKey = trim($val[0])|replace:"\r":""}
						{else}
							{$value = $p.option[$smarty.foreach.nVAL.index]|replace:"\r":""}
							{$valueKey = trim($p.option[$smarty.foreach.nVAL.index])|replace:"\r":""}
						{/if}

						{if $p.option[$smarty.foreach.nVAL.index]|strstr:"["}
							<optgroup label="{$value}">
						{else}
							<option {if $valueKey == $p.value}selected{/if} {if in_array($valueKey, $p.disabled_options|default:[])}disabled{/if} value="{$valueKey}">{$value}</option>
							{if $valueKey == $p.value}{$FIND = 1}{/if}
						{/if}
						{if $p.option[$smarty.foreach.nVAL.index]|strstr:"["}
							</optgroup>
						{/if}
					{/foreach}
					{if !$FIND && $p.value != ''}
						<option style="color:red;background:#fcc;" value="{$p.value}" selected>{$p.value}</option>
					{/if}
				</select>
				{if $p.help}
				<div class="input-group-append">
					<span class="input-group-text p-1" style="cursor:pointer;" title="{$p.help}">&#xf128;</span>
				</div>
				{/if}
			</div>
		{elseif $p.type == 'json' || $p.type == 'textarea'}
			<textarea id="{md5($p.name)}" ischanged="0" onmouseout="input_onmouseout(this);" onfocusout="input_onmouseout(this);" {if $p.maxlength}maxlength='{$p.maxlength}'{/if} placeholder="{$p.placeholder}" class="form-control" style="{$p.style}" name="{$D.C.Security->registerSecurityD($p.name)}">{$p.value}</textarea>
		{elseif $p.type == 'wysiwyg'}
		{*https://developer.mozilla.org/en-US/docs/Web/API/Document/execCommand*}
			<div data-input-editor>
			<div class="wysiwyg-toolbar" role="toolbar" aria-label="Textformatierung">
				
				<div class="btn-group Only4Editor {md5($p.name)}_Only4Editor">
					<button type="button" class="btn" onclick="document.getElementById('{$p.name}edit').contentWindow.document.execCommand('undo', false, null);"><i class="fa fa-undo" ></i></button>
					<button type="button" class="btn" onclick="document.getElementById('{$p.name}edit').contentWindow.document.execCommand('redo', false, null);"><i class="fa fa-redo" ></i></button>
				</div>
				
				
				<div class="btn-group Only4Editor {md5($p.name)}_Only4Editor">
					<button type="button" class="btn" title="Fett" aria-label="Fett" onclick="document.getElementById('{$p.name}edit').contentWindow.document.execCommand('bold', false, null);"><i class="fa fa-bold" ></i></button>
					<button type="button" class="btn" title="Kursiv" aria-label="Kursiv" onclick="document.getElementById('{$p.name}edit').contentWindow.document.execCommand('italic', false, null);"><i class="fa fa-italic" ></i></button>
					<button type="button" class="btn" title="Unterstrichen" aria-label="Unterstrichen" onclick="document.getElementById('{$p.name}edit').contentWindow.document.execCommand('underline', false, null);"><i class="fa fa-underline"></i></button>
					<button type="button" class="btn" title="Durchgestrichen" aria-label="Durchgestrichen" onclick="document.getElementById('{$p.name}edit').contentWindow.document.execCommand('strikeThrough', false, null);"><i class="fa fa-strikethrough"></i></button>
				</div>
				
				<div class="btn-group Only4Editor {md5($p.name)}_Only4Editor">
					<button class="btn btn-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
						<i class='fa fa-align-left'></i>
					</button>
					<div class="dropdown-menu text-center">
						<button type="button" class="btn" onclick="document.getElementById('{$p.name}edit').contentWindow.document.execCommand('justifyLeft', false, null);"><i class='fa fa-align-left'></i></button>
						<button type="button" class="btn" onclick="document.getElementById('{$p.name}edit').contentWindow.document.execCommand('justifyCenter', false, null);"><i class='fa fa-align-center'></i></button>
						<button type="button" class="btn" onclick="document.getElementById('{$p.name}edit').contentWindow.document.execCommand('justifyRight', false, null);"><i class='fa fa-align-right'></i></button>
						<button type="button" class="btn" onclick="document.getElementById('{$p.name}edit').contentWindow.document.execCommand('justifyFull', false, null);"><i class='fa fa-align-justify'></i></button>
					</div>
				</div>

				<div class="btn-group Only4Editor {md5($p.name)}_Only4Editor">
					<button class="btn btn-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
						<i class='fa fa-indent'></i>
					</button>
					<div class="dropdown-menu text-center">
						<button type="button" class="btn" onclick="document.getElementById('{$p.name}edit').contentWindow.document.execCommand('indent', false, null);"><i class='fa fa-indent'></i></button>
						<button type="button" class="btn" onclick="document.getElementById('{$p.name}edit').contentWindow.document.execCommand('outdent', false, null);"><i class='fa fa-outdent'></i></button>
					</div>
				</div>

				<div class="btn-group Only4Editor {md5($p.name)}_Only4Editor">
					<button class="btn btn-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
						<i class='fa fa-list-ul'></i>
					</button>
					<div class="dropdown-menu text-center">
						<button type="button" class="btn" onclick="document.getElementById('{$p.name}edit').contentWindow.document.execCommand('insertUnorderedList', false, null);"><i class='fa fa-list-ul'></i></button>
						<button type="button" class="btn" onclick="document.getElementById('{$p.name}edit').contentWindow.document.execCommand('insertOrderedList', false, null);"><i class='fa fa-list-ol'></i></button>
					</div>
				</div>
				
				<button type="button" class="btn Only4Editor {md5($p.name)}_Only4Editor" title="Formatierung entfernen" onclick="document.getElementById('{$p.name}edit').contentWindow.document.execCommand('removeFormat', false, null);"><i class='fa fa-eraser'></i></button>
			

				<div class="btn-group">
					<button type="button" class="btn" data-editor-source-toggle title="HTML-Quelltext" aria-label="HTML-Quelltext" onclick="$('.{md5($p.name)}_Only4Editor').toggle();$('.{md5($p.name)}_edit').toggle();$('.{md5($p.name)}_code').toggle();"><i class="fa fa-code"></i></button>
				</div>

				{if $p.help}
				<span class="btn" title="{$p.help}">&#xf128;</span>
				{/if}
			</div>
			<small data-editor-code-protected class="text-body-secondary" role="status" hidden>{i18n key='input_editor_code_protected'}</small>
			<div class="resizable wysiwyg-content" style="padding:0px;margin:0px;height:100px;position:relative;{if $p.style}{$p.style}{/if}">
				
				<iframe sandbox="allow-same-origin" style="min-height:100px;height:100%;display:;width:100%;overflow:auto;" width="100%" height="100%" scrolling="auto" id="{$p.name}edit" class="form-control code {md5($p.name)}_edit"></iframe>
				<textarea ischanged="0" style="min-height:100px;width:100%;height:100%;display:none;" {if $p.maxlength}maxlength='{$p.maxlength}'{/if} class="form-control preview {md5($p.name)}_code" oninput="document.getElementById('{$p.name}edit').contentWindow.document.body.innerHTML = this.value;input_onmouseout(this);" id="{$p.name}" name="{$D.C.Security->registerSecurityD($p.name)|escape}">{$p.value}</textarea>

			</div>
			<script>
				$( function() {
					input_initialize(document);
				} );
			</script>
			</div>
		{elseif $p.type ==  'datetime'}
				<input id="{md5($p.name)}" type="hidden" name="{$D.C.Security->registerSecurityD($p.name)}" value="{$p.value}">
				<input type="datetime-local" ischanged="0" 
				{if $p.required}required{/if}
				onchange="document.getElementById('{md5($p.name)}').value = (this.value ? Date.parse(this.value)/ 1000 : '');{$p.onchange}"
				onmouseout="input_onmouseout(this);" onfocusout="input_onmouseout(this);" class="form-control" style="text-align:right;" placeholder="{$p.placeholder}" value="{if $p.value}{date("Y-m-d\TH:i",(int)$p.value)}{/if}">
		{elseif $p.type ==  'checkbox'}{*ToDo: Active Box muss gesetzt werden, auch nicht bewust ob 0/1 oder 1/-2 sein soll*}
			<input id="{md5($p.name)}" ischanged="0" type="hidden" name="{$D.C.Security->registerSecurityD($p.name)}" value="{$p.value}">
				{if !$p.option}{$p.option = [0 => 1, 1 => 0 ]}{/if}
			<input class="form-check-input" {if $p.title}title="{$p.title}"{/if} 
			onclick="{if $p.option}document.getElementById('{md5($p.name)}').value = (this.checked)?'{$p.option[0]}':'{$p.option[1]}';{else}document.getElementById('id{md5($p.name)}ACTIVE').value = (this.checked)?1:-2;document.getElementById('{if $p.id}{$p.id}{else}checkbox_{md5($p.name)}{/if}').value = (this.checked)?1:0;{/if} 
			
			{if $p.onclick}{$p.onclick}{/if}" 
			onchange="document.getElementById('{md5($p.name)}').setAttribute('ischanged', (this.checked === this.defaultChecked ?0:1) );"
			type="checkbox" {if $p.value && $p.value > 0}checked{/if}>
			
		{elseif $p.type ==  'number'}
			<input type="number"{if !$p.always_submit} ischanged="0"{/if}{if $p.title} title="{$p.title}"{/if}{if $p.step} step="{$p.step|escape}"{/if}{if $p.pattern} pattern="{$p.pattern}"{/if}{if isset($p.max) && $p.max !== ''} max="{$p.max|escape}"{/if}{if isset($p.min) && $p.min !== ''} min="{$p.min|escape}"{/if}{if $p.required} required{/if}{if !$p.readonly} onmouseout="{if !$p.always_submit}input_onmouseout(this);{/if}{$p.onmouseout}" onfocusout="{if !$p.always_submit}input_onmouseout(this);{/if}{$p.onfocusout}" onchange="this.value = parseFloat(this.value.replace(/,/, '.'));{$p.onchange}"{else} readonly="readonly"{/if} lang="en-150" onkeyup="{$p.onkeyup}" id="{if $p.id}{$p.id|escape}{else}{md5($p.name)}{/if}" class="form-control" style="text-align:right;{$p.style}"{if $p.maxlength} maxlength='{$p.maxlength}'{/if} placeholder="{$p.placeholder}" name="{$D.C.Security->registerSecurityD($p.name)}" value="{$p.value}">
			<style>
			input[type=number]::-webkit-outer-spin-button,input[type=number]::-webkit-inner-spin-button { -webkit-appearance: none;margin: 0;}
			input[type=number] { -moz-appearance:textfield;}
			</style>
		{elseif $p.type ==  'label'}
			<label>{$p.value}</label>
		{elseif $p.type ==  'hidden'}{*Change muss getriggert werden um ischanged zu prüfen: $('#').val('-2').trigger('change');*}
			<input ischanged="{$p.ischanged}" type="hidden" onchange="input_onmouseout(this);" id="{if $p.id}{$p.id}{else}{md5($p.name)}{/if}" name="{$D.C.Security->registerSecurityD($p.name)}" value="{$p.value}">
		{elseif $p.type == 'button' || $p.type == 'submit'}
			{if $p.name}
				<input ischanged="{$p.ischanged}" type="hidden" onchange="input_onmouseout(this);" id="{if $p.id}{$p.id}{else}{md5($p.name)}{/if}" name="{$D.C.Security->registerSecurityD($p.name)}" value="{$p.value}">{/if}
			<button {if $p.class}class="btn {$p.class}"{/if} type="{$p.type}" 
			{if $p.onclick}onclick="{$p.onclick} document.getElementById('{if $p.id}{$p.id}{else}{md5($p.name)}{/if}').setAttribute('ischanged', '1');"{/if}
			>{$p.label}</button>
		{elseif $p.type == 'password'}
			<input type="password" ischanged="{if isset($p.ischanged)}{$p.ischanged}{else}0{/if}" {if $p.title}title="{$p.title|escape}"{/if}
				{if $p.minlength}minlength="{$p.minlength|escape}"{/if}
				{if !$p.readonly}onchange="input_onmouseout(this);{if $p.onchange}{$p.onchange}{/if}"{else}readonly="readonly"{/if}
				id="{if $p.id}{$p.id|escape}{else}{md5($p.name)}{/if}"
				class="form-control{if $p.ischanged} bg-warning-subtle border-warning{/if}{if $p.class} {$p.class|escape}{/if}{if $p.required} border-danger{/if}"
				{if $p.required}required{/if}
				{if $p.style}style="{$p.style|escape}"{/if}
				{if $p.maxlength}maxlength="{$p.maxlength|escape}"{/if}
				{if $p.placeholder}placeholder="{$p.placeholder|escape}"{/if}
				autocomplete="new-password"
				{if $p.name}name="{$D.C.Security->registerSecurityD($p.name)}"{/if}>
		{else}
			{*<div class="form-floating mb-2">*}

				<input type="{$p.type}" ischanged="{$p.ischanged}" list="{md5($p.name)}"
				{if $p.title}title="{$p.title}"{/if}
				{if $p.minlength}minlength="{$p.minlength}"{/if}
				{if !$p.readonly}
					onchange="input_onmouseout(this);{if $p.onchange}{$p.onchange}{/if}"
				{else}
					readonly="readonly"
				{/if}
				id="{if $p.id}{$p.id}{else}{md5($p.name)}{/if}"
				
				class="form-control{if $p.ischanged} bg-warning-subtle border-warning{/if}{if $p.class} {$p.class}{/if}{if $p.required} border-danger{/if}"
				
				{if $p.required} required{/if}
				{if $p.style} style="{$p.style}"{/if}
				{if $p.maxlength} maxlength='{$p.maxlength}'{/if} 
				{if $p.placeholder} placeholder="{$p.placeholder}"{/if}
				{if $p.name} name="{$D.C.Security->registerSecurityD($p.name)}"{/if}
				{if isset($p.value)} value="{$p.value}"{/if}>
				{*<label for="{if $p.id}{$p.id}{else}{$p.name}{/if}">{$p.placeholder}</label>
			</div>*}
			{*if $p.option}
				<datalist id="{md5($p.name)}">
					{foreach name=nVAL from=$p.option key="kVAL" item="VAL"}
						{$value = $p.option[$smarty.foreach.nVAL.index]|replace:"\r":""}
						<option value="{$value}"></option>
					{/foreach}
				</datalist>
			{/if*}
			{if $p.enum}
				<button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
					enum
				</button>
				<ul class="dropdown-menu">
				{$_enum = json_decode(str_replace(['false','true'],['0','1'], $p.enum))}
					<li class="dropdown-item" onclick="$('[name=\'{$p.name}\']').val('');">---</li>
				{foreach from=$_enum key='kEnum' item='Enum'}
					<li class="dropdown-item" onclick="$('[name=\'{$p.name}\']').val('{$Enum}');">{$Enum}</li>
				{/foreach}
				</ul>
			{/if}
		{/if}
		
		
	{if !$smarty.capture.js_input_initialized}
		{capture name="js_input_initialized"}1{/capture}
		<script>
		{literal}
		function initImageFileDrop(widget) {
			widget.querySelectorAll('.img-add, .img-tile').forEach(function(zone) {
			function highlight(active) {
				zone.classList.toggle('bg-warning-subtle', active);
			}
			zone.addEventListener('dragover', function(event) {
				if (!Array.from(event.dataTransfer.types).includes('Files')) return;
				event.preventDefault();
				var input = widget.querySelector('.img-file');
				if (!input || input.disabled) {
					highlight(false);
					event.dataTransfer.dropEffect = 'none';
					return;
				}
				highlight(true);
				event.dataTransfer.dropEffect = 'copy';
			});
			zone.addEventListener('dragleave', function(event) {
				if (!event.relatedTarget || !zone.contains(event.relatedTarget)) highlight(false);
			});
			zone.addEventListener('dragend', function() { highlight(false); });
			zone.addEventListener('drop', function(event) {
				highlight(false);
				if (!Array.from(event.dataTransfer.types).includes('Files')) return;
				event.preventDefault();
				var input = widget.querySelector('.img-file');
				if (!input || input.disabled) return;
				var transfer = new DataTransfer();
				Array.from(event.dataTransfer.files).forEach(function(file) { transfer.items.add(file); });
				input.files = transfer.files;
				input.dispatchEvent(new Event('change', { bubbles: true }));
			});
			});
		}
		function initImageUploadQueue(widget) {
			var form = widget.closest('form');
			if (!form || form.dataset.imageQueueInitialized) return;
			form.dataset.imageQueueInitialized = '1';
			var groups = [], pending = [], context = [], action = 'save', done = 0, running = false, started = false, active = null;
			function progress() {
				groups.forEach(function(group) {
					var selected = group.files.length > 0;
					group.status.hidden = !selected;
					group.bar.hidden = !selected;
					if (!selected) return;
					group.status.textContent = group.done + '/' + group.files.length;
					group.bar.value = group.done / group.files.length * 100;
					if (group.plus) group.plus.hidden = true;
					if (group.badge) group.badge.classList.add('d-none');
				});
			}
			function leaving(event) { event.preventDefault(); event.returnValue = ''; }
			form.addEventListener('submit', async function(event) {
				event.preventDefault();
				event.stopImmediatePropagation();
				if (running) return;
				if (!started) {
					action = form.querySelector('[name="R[ACTION]"]')?.value || 'save';
					context = Array.from(form.querySelectorAll('[data-upload-context][name]:not(:disabled)')).map(function(input) {
						return [input.name, input.value];
					});
					groups = Array.from(form.querySelectorAll('.img-input, .file-upload-queue')).filter(function(field) {
						return field.querySelector('.img-file, input[type="file"]');
					}).map(function(field) {
						var input = field.querySelector('.img-file, input[type="file"]'), errorText = field.imageUploadError;
						if (!errorText) {
							errorText = document.createElement('div');
							errorText.className = 'img-upload-error small text-danger';
							errorText.setAttribute('role', 'alert');
							field.after(errorText);
							field.imageUploadError = errorText;
						}
						return { input: input, files: input.disabled ? [] : Array.from(input.files), done: 0,
							queued: field.dataset.uploadQueue === '1', errorText: errorText,
							status: field.querySelector('.img-progress'), bar: field.querySelector('.img-progressbar'),
							plus: field.querySelector('.img-add > i'), badge: field.querySelector('.img-addcount') };
					});
					pending = groups.filter(function(group) { return group.queued; }).flatMap(function(group) {
						return group.files.map(function(file) { return { name: group.input.name, file: file, group: group }; });
					});
					done = 0;
				}
				groups.forEach(function(group) { group.errorText.hidden = true; });
				progress();
				running = true;
				window.addEventListener('beforeunload', leaving);
				var controls = Array.from(form.elements), disabled = controls.map(function(input) { return input.disabled; });
				var body = new FormData(form);
				controls.forEach(function(input) { input.disabled = true; });
				var url = new URL(form.action, location.href);
				url.searchParams.set('R[UploadQueue]', '1');
				async function send(data, count) {
					data.set('R[UploadToken]', widget.dataset.uploadToken);
					var response = await fetch(url.href, { method: 'POST', credentials: 'same-origin', body: data });
					if (response.redirected) throw new Error('Anmeldung abgelaufen. Seite neu laden.');
					var result;
					try { result = await response.json(); }
					catch (error) { throw new Error('Keine gueltige Upload-Antwort (HTTP ' + response.status + '). Serverlimit oder Anmeldung pruefen.'); }
					if (!response.ok || result.saved !== true || result.received !== count) throw new Error(result.error || 'Upload wurde nicht vollstaendig bestaetigt.');
					if (result.info) window.alert(result.info);
				}
				try {
					if (!started) {
						active = groups.find(function(group) { return !group.queued && group.files.length; }) || groups[0];
						form.querySelectorAll('[data-upload-queue] input[type="file"]').forEach(function(input) { body.delete(input.name); });
						await send(body, 0);
						groups.forEach(function(group) { if (!group.queued) group.done = group.files.length; });
						progress();
						started = true;
					}
					while (done < pending.length) {
						var entry = pending[done], data = new FormData();
						active = entry.group;
						data.set('R[ACTION]', action);
						data.set('R[UploadOnly]', '1');
						context.forEach(function(input) {
							data.append(input[0], input[1]);
						});
						data.set('R[FileModified]', JSON.stringify({ [entry.file.name.toLowerCase()]: entry.file.lastModified }));
						data.append(entry.name, entry.file);
						await send(data, 1);
						done++;
						entry.group.done++;
						progress();
					}
					window.removeEventListener('beforeunload', leaving);
					location.assign(form.action);
				} catch (error) {
					active.errorText.hidden = false;
					active.errorText.textContent = 'Upload gestoppt' + (started && pending[done] ? ' bei ' + pending[done].file.name : '') + ': ' + error.message
						+ ' (' + active.done + ' / ' + active.files.length + ' hochgeladen). Speichern versucht den verbleibenden Upload erneut.';
					console.error('Upload:', error);
				} finally {
					running = false;
					controls.forEach(function(input, index) {
						input.disabled = disabled[index] || started && input.type !== 'submit';
					});
					if (!started) window.removeEventListener('beforeunload', leaving);
				}
			}, true);
		}
		function initImageInputs(root) {
			root.querySelectorAll('.file-upload-queue[data-upload-queue="1"]').forEach(initImageUploadQueue);
			root.querySelectorAll('.img-input').forEach(function(widget) {
				if (widget.dataset.init) return;
				widget.dataset.init = 1;
				initImageFileDrop(widget);
				if (widget.dataset.uploadQueue === '1') initImageUploadQueue(widget);
				var $w = $(widget), max = parseInt(widget.dataset.max) || 0, drag = null;
				var input = widget.querySelector('.img-file'), preview = widget.querySelector('[data-image-previews]');
				var sortable = '.img-tile[draggable="true"], .img-pending[draggable="true"]';
				var tiles = function() { return $w.children('.img-tile:not(.d-none)'); };
				var pending = function() { return $w.children('.img-pending'); };
				var showCount = function(count) {
					$w.find('.img-addcount').text(count).toggleClass('d-none', !count);
				};
				var syncFiles = function() {
					var transfer = new DataTransfer();
					pending().each(function() { transfer.items.add(this.imageFile); });
					input.files = transfer.files;
					showCount(input.files.length);
				};
				var refresh = function() {
					var n = tiles().length;
					tiles().each(function(i) { $(this).find('.img-sort').val(i); });
					$w.find('.img-add').toggleClass('d-none', max > 0 && n >= max);
					$w.find('.img-file').prop('multiple', !max || max - n > 1);
					$w.next('.form-text').find('.img-n').text(n);
				};
				$w.on('click', '.img-del', function() {
					var t = $(this).closest('.img-tile'), m = $w.find('.img-mainval');
					t.find('.img-delflag').prop('disabled', false);
					t.addClass('d-none');
					if (m.val() == t.data('fid')) {
						m.val('');
						$w.find('.img-main i').removeClass('fa-solid text-warning').addClass('fa-regular text-white');
					}
					refresh();
				});
				$w.on('click', '.img-main', function() {
					$w.find('.img-mainval').val($(this).closest('.img-tile').data('fid'));
					$w.find('.img-main i').removeClass('fa-solid text-warning').addClass('fa-regular text-white');
					$(this).find('i').removeClass('fa-regular text-white').addClass('fa-solid text-warning');
				});
				$w.on('change', '.img-file', function() {
					var k = this.files.length, n = tiles().length;
					if (max && n + k > max) {
						alert('Maximal ' + max + ' Bilder erlaubt (noch ' + (max - n) + ' frei).');
						this.value = '';
						k = 0;
					}
					showCount(k);
					if (!preview) return;
					pending().each(function() { URL.revokeObjectURL(this.querySelector('img').src); }).remove();
					Array.from(this.files).forEach(function(file) {
						var tile = preview.content.firstElementChild.cloneNode(true), image = tile.querySelector('img');
						tile.imageFile = file;
						tile.title = image.alt = file.name;
						if (file.type.startsWith('image/')) {
							var url = URL.createObjectURL(file);
							image.addEventListener('load', function() { URL.revokeObjectURL(url); }, {once: true});
							image.addEventListener('error', function() { URL.revokeObjectURL(url); }, {once: true});
							image.src = url;
						}
						preview.before(tile);
					});
				});
				$w.on('click', '.img-pending-del', function() {
					var tile = this.closest('.img-pending');
					URL.revokeObjectURL(tile.querySelector('img').src);
					tile.remove();
					syncFiles();
				});
				$w.on('dragstart', sortable, function(e) {
					drag = this;
					e.originalEvent.dataTransfer.effectAllowed = 'move';
					e.originalEvent.dataTransfer.setData('text/plain', '');
					$(this).addClass('opacity-50');
				});
				$w.on('dragover', function(e) { if (drag) e.preventDefault(); });
				$w.on('dragover', sortable, function(e) {
					if (!drag || drag === this) return;
					e.preventDefault();
					var r = this.getBoundingClientRect();
					if (e.originalEvent.clientX - r.left > r.width / 2) $(this).after(drag); else $(this).before(drag);
					if (drag.classList.contains('img-pending')) syncFiles();
				});
				$w.on('dragend', sortable, function() {
					$(this).removeClass('opacity-50');
					drag = null;
					refresh();
				});
				refresh();
			});
		}
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', function() { initImageInputs(document); }, {once: true});
		} else {
			initImageInputs(document);
		}
		{/literal}
		input_onmouseout = function(el) 
		{
		 let unchanged = false;

		if (el.type === "checkbox") {
			/* Checkbox: checked vs. defaultChecked */
			unchanged = (el.checked === el.defaultChecked);
		}
		else if (el.tagName === "SELECT") {
			/* Select: aktueller Wert vs. ursprünglicher Wert */
			unchanged = (el.value === el.defaultValue);
		}
		else {
			/* Alle anderen: value vs. defaultValue */
			unchanged = (el.value === el.defaultValue);
		}

			if (unchanged) {
				el.classList.remove("bg-warning-subtle", "border-warning");
				el.setAttribute('ischanged', '0');
			}
			else {
				el.classList.add("bg-warning-subtle", "border-warning");
				el.setAttribute('ischanged', '1');
			}
		};

		{literal}
		window.input_initialize = function(root) {
			if (window.initImageInputs) window.initImageInputs(root);
			root.querySelectorAll('[data-input-editor]').forEach(function(editor) {
				if (editor.dataset.initialized) return;
				editor.dataset.initialized = '1';
				const source = editor.querySelector('textarea');
				const frame = editor.querySelector('iframe');
				const body = frame.contentDocument.body;
				const sourceToggle = editor.querySelector('[data-editor-source-toggle]');
				const note = editor.querySelector('[data-editor-code-protected]');
				const toolbar = editor.querySelectorAll('.wysiwyg-toolbar button:not([data-editor-source-toggle])');
				const visualControls = editor.querySelectorAll('.Only4Editor');
				let sourceVisible = false;
				body.innerHTML = source.value;
				let previewHtml = body.innerHTML;
				const showSource = function(show) {
					sourceVisible = show;
					source.style.display = show ? 'block' : 'none';
					frame.style.display = show ? 'none' : '';
					visualControls.forEach(function(control) { control.style.display = show ? 'none' : ''; });
				};
				const protectCode = function() {
					const protectedCode = /\{(?=[^\s}])|<\s*(?:script|style)(?=[\s/>])|<[a-z][^>]*\s+on[a-z][\w:-]*\s*=|<[a-z][^>]*\s+(?:href|src|action|formaction)\s*=\s*['"]?\s*javascript\s*:/i.test(source.value);
					body.contentEditable = protectedCode ? 'false' : 'true';
					toolbar.forEach(function(button) { button.disabled = protectedCode; });
					note.hidden = !protectedCode;
					if (protectedCode && !sourceVisible) showSource(true);
				};
				const sync = function() {
					if (body.contentEditable !== 'true' || body.innerHTML === previewHtml) return;
					source.value = body.innerHTML;
					input_onmouseout(source);
					source.dispatchEvent(new Event('input', { bubbles: true }));
				};

				body.addEventListener('input', sync);
				source.addEventListener('input', function() {
					previewHtml = body.innerHTML;
					protectCode();
				});
				sourceToggle.addEventListener('click', function() { sourceVisible = source.style.display !== 'none'; });
				const colors = getComputedStyle(frame);
				Object.assign(body.style, { backgroundColor: colors.backgroundColor, color: colors.color, colorScheme: colors.colorScheme, fontFamily: colors.fontFamily, fontSize: '14px' });
				editor.querySelectorAll('.wysiwyg-toolbar button').forEach(function(button) {
					button.addEventListener('mousedown', function(event) { event.preventDefault(); });
					button.addEventListener('click', function() {
						if (!button.hasAttribute('data-editor-source-toggle')) sync();
					});
				});
				protectCode();
			});
			if (root.querySelector('[data-input-editor]')) $(root).find('.resizable').resizable({ minHeight: 100, minWidth: 150 });
		};
		{/literal}

		window.input_initializeForms = function(root) {

			/* Alle Formulare auf der Seite */
			const forms = root.querySelectorAll("form");

			forms.forEach(form => {
				if (form.dataset.inputInitialized) return;
				form.dataset.inputInitialized = '1';
				/* Nur SELECTS innerhalb dieses Formulars */
				form.querySelectorAll("select").forEach(el => {
					el.defaultValue = el.value;
				});
				form.addEventListener("submit", function () {

					const inputs = form.querySelectorAll("input, select, textarea");
					const disabledElements = [];

					inputs.forEach(el => {
						/* Prüfen ob ischanged vorhanden und gleich "0" */
						if (el.getAttribute("ischanged") === "0" || el.getAttribute("ischanged") === "") {
							disabledElements.push(el);
							el.disabled = true;
						}
					});

					/* Nach dem Submit wieder aktivieren
					setTimeout(() => {
						disabledElements.forEach(el => el.disabled = false);
					}, 200);
					*/
				});

			});

		};
		if (document.readyState === 'complete') window.input_initializeForms(document);
		else window.addEventListener("load", () => window.input_initializeForms(document), { once: true });
		</script>
	{/if}
{/strip}
{/function}


{function name=table head=[] rows=[]}
{strip}
<table class="table">
    <thead class="sticky-top">
        <tr>
            {foreach from=$head key="kH" item="H"}
                <th>{$H.label}</th>
            {/foreach}
        </tr>
    </thead>

    <tbody>
        {foreach $rows as $rowIndex => $row}
            <tr>
                {foreach $head as $colKey => $header}
                    <td>
						{if $row[$colKey].type != 'raw'}
							{foreach from=$header item=fieldValue key=fieldName}
								{if !$row[$colKey][$fieldName]}{$row[$colKey][$fieldName] = $fieldValue}{/if}
							{/foreach}
							{input p=$row[$colKey]}
                        {else}
                            {$row[$colKey].value}
                        {/if}
                    </td>
                {/foreach}
            </tr>
        {/foreach}
    </tbody>
</table>
{/strip}
{/function}

{include file="include/tree.tpl"}
{block name="body_end" append}
	{include file="include/tree.tpl"}
{/block}