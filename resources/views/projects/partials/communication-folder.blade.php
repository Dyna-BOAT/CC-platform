<div>
    <div class="col-md-3" style="float:left; margin-top:30px;">
        <label>Communication model</label><br />
        <select name="communication_model" id="communication_model" class="form-select col-md-6 btn btn-sm btn-outline-dark ms-2 col-md-3" style="float:left">
            <option value="rfi">RFI</option>
            <option value="rfc">RFC</option>
            <option value="ms">MWS</option>
        </select>
        <label>Potražuje</label><br />
        <select name="potrazuje" id="potrazuje" class="form-select col-md-6 btn btn-sm btn-outline-dark ms-2 col-md-3" style="float:left">
            <option value=""></option>
        </select><br />
        <label>Odgovara</label><br />
        <select name="odgovara" id="potrazuje" class="form-select col-md-6 btn btn-sm btn-outline-dark ms-2 col-md-3" style="float:left">
            <option value=""></option>
        </select><br />
        <label>Potvrđuje</label><br />
        <select name="potvrdjuje" id="potrazuje" class="form-select col-md-6 btn btn-sm btn-outline-dark ms-2 col-md-3" style="float:left">
            <option value=""></option>
        </select><br />
        <label>Opis</label><br />
        <input name="opis" id="opis" value="" class="form-control col-md-6 btn btn-sm btn-outline-dark ms-2 col-md-3" style="float:left">
        <input name="project_id" id="project_id" value="{{ $project->id }}" hidden>
        <button type="submit" class="btn btn-sm btn-outline-dark ms-2 col-md-3" style="float:left; margin-top:25px;">Sačuvaj</button>
    </div>
    <div class="col-md-3" style="float:left; text-align: center; margin-top:30px;">
        PRIKAZ 3D MODELA
    </div>
</div>