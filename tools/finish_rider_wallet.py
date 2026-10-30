from pathlib import Path
root=Path(__file__).resolve().parent.parent
p=root/'rider/assets/rider.js'
s=p.read_text(encoding='utf-8')
start=s.index('<form class="panel stack" data-finance="payout">')
end=s.index('</form>',start)+len('</form>')
s=s[:start]+'''<div class="panel"><h2>AYOO Pay withdrawals</h2><p class="muted">Choose any available PayMongo bank or e-wallet. AYOO pays the transfer fee.</p><a class="secondary" href="wallet.php">Open AYOO Pay →</a></div>'''+s[end:]
p.write_text(s,encoding='utf-8',newline='\n')
print('Rider finance now opens AYOO Pay for withdrawals.')
