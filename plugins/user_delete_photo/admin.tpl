<div class="titrePage">
  <h2>user delete photo</h2>
</div>
{if isset ($gestionA)}
	<div>
		<form method="post">
			<fieldset>
				<legend>{'Add information before'|@translate}</legend>
		{html_options name="infoudp" options=$gestionA.OPTIONS selected=$gestionA.SELECTED}
				<br>	
				<br>
					<div style="text-align:center;">
					<input class="submit" name="submitudp" type="submit" value="{'Save Settings'|@translate}">
					</div>
			</fieldset>
		</form>
	</div>
{/if}